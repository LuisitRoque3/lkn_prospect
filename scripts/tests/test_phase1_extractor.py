import os
import sys
import tempfile
import threading
import types
import unittest
from unittest.mock import MagicMock, patch

SCRIPTS_DIR = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
if SCRIPTS_DIR not in sys.path:
    sys.path.insert(0, SCRIPTS_DIR)

for _mod in ('mysql', 'mysql.connector', 'requests', 'bs4'):
    if _mod not in sys.modules:
        try:
            __import__(_mod)
        except ImportError:
            fake = types.ModuleType(_mod)
            if _mod == 'mysql.connector':
                fake.Error = Exception
                fake.connect = MagicMock()
                sys.modules['mysql'].connector = fake
            elif _mod == 'bs4':
                fake.BeautifulSoup = MagicMock()
            sys.modules[_mod] = fake

import extractor_empleos as ee
import extractor_inteligente as ei
import orquestador as orq


class Phase1ExtractorTest(unittest.TestCase):
    def test_existing_company_is_not_discarded_and_preserves_new_vacancy_signal(self):
        fake_vacancies = [{
            'empresa': 'Transportes del Bajío SA',
            'puesto': 'Controlador de inventarios',
            'puesto_puente_categoria': 'Controlador de inventarios',
            'ciudad': 'Querétaro',
            'external_id': 'ABC1234567890123',
            'portal': 'computrabajo',
            'salario_min_mxn': 8500,
            'salario_max_mxn': 9500,
            'salario_periodicidad': 'mensual',
            'dolores': ['excel avanzado'],
            'erps': ['SAP'],
            'descripcion_disponible': 'Manejo de SAP y Excel avanzado, $8,500 a $9,500 mensual',
            'evidencia_textual': 'Manejo de SAP y Excel avanzado',
            'url_vacante': 'https://mx.computrabajo.com/ofertas-de-trabajo/oferta-ABC1234567890123',
            'publicada_en': None,
        }]
        existing_map = {
            'transportes del bajío sa': {
                'id': 42,
                'telefono_whatsapp': '524421234567',
                'telefono_fijo_oficina': None,
                'correo_corporativo': 'ops@bajio.mx',
                'url_origen': 'bajio.mx',
                'ubicacion_local': 'Querétaro, Qro',
            }
        }

        with patch.object(ee, 'buscar_vacantes_web', return_value=fake_vacancies), \
             patch.object(ee, '_cargar_mapa_empresas_existentes', return_value=existing_map), \
             patch.object(ee, 'obtener_datos_places') as mock_places:
            leads = ee.motor_empleos_y_enriquecimiento('transporte y logística', 'Querétaro')

            mock_places.assert_not_called()
            self.assertEqual(len(leads), 1)
            self.assertEqual(leads[0]['empresa'], 'Transportes del Bajío SA')
            self.assertIn('senal_estructurada', leads[0])
            self.assertEqual(leads[0]['senal_estructurada']['vacante']['salario_min_mxn'], 8500)
            self.assertTrue(leads[0]['senal_estructurada']['estimaciones_economicas']['es_estimacion'])

    def test_company_without_phone_and_low_salary_is_preserved(self):
        fake_vacancies = [{
            'empresa': 'Distribuidora Sin Teléfono SA',
            'puesto': 'Auxiliar de compras',
            'puesto_puente_categoria': 'Auxiliar de compras',
            'ciudad': 'Monterrey',
            'external_id': 'DEF9876543210987',
            'portal': 'computrabajo',
            'salario_min_mxn': 7800,
            'salario_max_mxn': 7800,
            'salario_periodicidad': 'mensual',
            'dolores': ['conciliación'],
            'erps': [],
            'descripcion_disponible': 'Sueldo $7,800 mensual, conciliación diaria',
            'evidencia_textual': 'Sueldo $7,800 mensual',
            'url_vacante': 'https://mx.computrabajo.com/ofertas-de-trabajo/oferta-DEF9876543210987',
            'publicada_en': None,
        }]

        with patch.object(ee, 'buscar_vacantes_web', return_value=fake_vacancies), \
             patch.object(ee, '_cargar_mapa_empresas_existentes', return_value={}), \
             patch.object(ee, 'enriquecer_gratis_primero', return_value={'telefono': None, 'correo': 'N/A', 'web': 'N/A'}), \
             patch.object(ee, 'obtener_datos_places', return_value=([], None)):
            leads = ee.motor_empleos_y_enriquecimiento('distribuidores mayoristas', 'Monterrey')

            self.assertEqual(len(leads), 1)
            self.assertIsNone(leads[0]['telefono_whatsapp'])
            self.assertIsNotNone(leads[0]['identidad_empresa_hash'])
            self.assertEqual(leads[0]['estado_identidad'], 'parcial')

    def test_salary_periodicity_separates_facts_from_estimates(self):
        smin, smax, per = ee._extraer_salario_y_periodicidad('Ofrecemos $4,500 semanal más prestaciones')
        self.assertEqual((smin, smax, per), (4500, 4500, 'semanal'))
        # No debe calcular estimación mensual anualizada si la periodicidad no es mensual
        est = ee._construir_estimaciones_separadas({
            'salario_min_mxn': smin, 'salario_max_mxn': smax, 'salario_periodicidad': per
        })
        self.assertIsNone(est)

    def test_vacancy_hash_is_idempotent_under_concurrent_runs(self):
        hashes = []
        lock = threading.Lock()

        def worker():
            h = ei.generar_hash_vacante(
                'computrabajo',
                'ABC1234567890123',
                'https://mx.computrabajo.com/ofertas/x-ABC1234567890123?utm_source=test',
                'Controlador de inventarios',
                'Querétaro'
            )
            with lock:
                hashes.append(h)

        threads = [threading.Thread(target=worker) for _ in range(20)]
        for t in threads:
            t.start()
        for t in threads:
            t.join()

        self.assertEqual(len(set(hashes)), 1)

    def test_orchestrator_aborts_when_commercial_reset_lock_exists(self):
        with tempfile.TemporaryDirectory() as tmpdir:
            storage_app = os.path.join(tmpdir, 'storage', 'app')
            os.makedirs(storage_app, exist_ok=True)
            lock_file = os.path.join(storage_app, 'commercial_reset.lock')
            with open(lock_file, 'w', encoding='utf-8') as f:
                f.write('{}')

            fake_script = os.path.join(tmpdir, 'scripts', 'orquestador.py')
            with patch.object(orq, '__file__', fake_script), \
                 patch.object(orq, 'registrar_ejecucion_omitida') as mock_omit, \
                 patch.object(orq, 'obtener_configuraciones_activas') as mock_cfg:
                orq.main()
                mock_omit.assert_called_once()
                mock_cfg.assert_not_called()


if __name__ == '__main__':
    unittest.main()
