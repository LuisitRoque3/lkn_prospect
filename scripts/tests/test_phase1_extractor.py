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
        identidad_bajio = ei.generar_identidad_empresa('Transportes del Bajío SA', 'Querétaro', '')
        existing_map = {
            identidad_bajio: {
                'id': 42,
                'identidad_empresa_hash': identidad_bajio,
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

    def test_persistir_leads_aborts_when_commercial_reset_lock_is_active(self):
        sample_leads = [{
            'empresa': 'Empresa Bloqueada SA',
            'giro_negocio': 'logística',
            'director_nombre': 'Ops',
            'correo_corporativo': 'N/A',
            'telefono_whatsapp': '524421110000',
            'tamano_estimado': 'Mediana',
            'ubicacion_local': 'Querétaro',
            'url_origen': 'bloqueada.mx',
            'fuente_descubrimiento': 'empleo',
            'vacantes_activas': 1,
            'puestos_buscados': 'Controlador de inventarios',
            'tamano_empresa': 'Contratando',
            'origen_detalles': 'Vacante',
            'organizacion_id': 1,
        }]
        with patch.object(ei, '_hay_reinicio_comercial_activo', return_value=True), \
             patch.object(ei, 'enriquecer_con_mexicopymes', return_value={}), \
             patch.object(ei, 'escanear_sitio_web_oficial', return_value={}):
            total, nuevos, errores = ei.persistir_leads_con_reporte(sample_leads)
            self.assertEqual(total, 1)
            self.assertEqual(nuevos, 0)
            self.assertEqual(len(errores), 1)
            self.assertEqual(errores[0]['fase'], 'lock')

    def test_persistir_leads_rolls_back_and_reports_error_when_signal_fails(self):
        fake_conn = MagicMock()
        fake_conn.is_connected.return_value = True
        fake_cur = MagicMock()
        fake_cur.fetchone.return_value = None
        fake_cur.lastrowid = 99
        fake_conn.cursor.return_value = fake_cur

        sample_leads = [{
            'empresa': 'Empresa Error Senal SA',
            'giro_negocio': 'logística',
            'director_nombre': 'Ops',
            'correo_corporativo': 'ops@errorsenal.mx',
            'telefono_whatsapp': '524429998888',
            'tamano_estimado': 'Mediana',
            'ubicacion_local': 'Monterrey',
            'url_origen': 'errorsenal.mx',
            'fuente_descubrimiento': 'empleo',
            'vacantes_activas': 1,
            'puestos_buscados': 'Auxiliar de compras',
            'tamano_empresa': 'Contratando',
            'origen_detalles': 'Vacante',
            'organizacion_id': 1,
            'senal_estructurada': {'tipo': 'vacante_puesto_puente', 'titulo': 'Vacante'},
        }]

        with tempfile.TemporaryDirectory() as tmpdir:
            lock_writer = os.path.join(tmpdir, 'motor_writer.lock')
            with patch.object(ei, '_hay_reinicio_comercial_activo', return_value=False), \
                 patch.object(ei, '_ruta_motor_writer_lock', return_value=lock_writer), \
                 patch.object(ei, 'escanear_sitio_web_oficial', return_value={}), \
                 patch.object(ei.mysql.connector, 'connect', return_value=fake_conn), \
                 patch.object(ei, 'persistir_senal_y_evidencia', side_effect=RuntimeError('DB constraint error')):
                total, nuevos, errores = ei.persistir_leads_con_reporte(sample_leads)
                self.assertEqual(total, 1)
                self.assertEqual(nuevos, 0)
                self.assertEqual(len(errores), 1)
                self.assertIn('DB constraint error', errores[0]['error'])
                fake_conn.rollback.assert_called()

    def test_homonyms_and_job_title_names_are_not_merged_by_name_alone(self):
        # Homónimos en ciudades distintas sin dominio -> identidades distintas
        h_mty = ei.generar_identidad_empresa('Servicios Integrales del Norte', 'Monterrey', 'N/A')
        h_qro = ei.generar_identidad_empresa('Servicios Integrales del Norte', 'Querétaro', 'N/A')
        self.assertIsNotNone(h_mty)
        self.assertNotEqual(h_mty, h_qro)

        # Nombre de puesto provisional -> identidad None (no verificada, nunca se fusiona)
        self.assertIsNone(ei.generar_identidad_empresa('Coordinador Logístico', 'Monterrey', 'N/A'))

    def test_deduplicar_leads_corrida_preserves_multiple_distinct_vacancies_for_same_company(self):
        lead_vac_1 = {
            'empresa': 'Transportes del Altiplano SA',
            'telefono_whatsapp': '524421112233',
            'ubicacion_local': 'Querétaro',
            'senal_estructurada': {
                'tipo': 'vacante_puesto_puente',
                'titulo': 'Vacante: Controlador de inventarios',
                'vacante': {
                    'portal': 'computrabajo',
                    'external_id': 'ext-vac-1',
                    'titulo_puesto': 'Controlador de inventarios',
                },
            },
        }
        lead_vac_2 = {
            'empresa': 'Transportes del Altiplano SA',
            'telefono_whatsapp': '524421112233',
            'ubicacion_local': 'Querétaro',
            'senal_estructurada': {
                'tipo': 'vacante_puesto_puente',
                'titulo': 'Vacante: Auxiliar de compras',
                'vacante': {
                    'portal': 'computrabajo',
                    'external_id': 'ext-vac-2',
                    'titulo_puesto': 'Auxiliar de compras',
                },
            },
        }
        lead_vac_1_dup = dict(lead_vac_1)

        resultado = orq.deduplicar_leads_corrida([lead_vac_1, lead_vac_2, lead_vac_1_dup])
        self.assertEqual(len(resultado), 2)
        puestos = {r['senal_estructurada']['vacante']['titulo_puesto'] for r in resultado}
        self.assertEqual(puestos, {'Controlador de inventarios', 'Auxiliar de compras'})

    def test_evidencia_insert_ignore_is_idempotent_under_concurrent_writes(self):
        import sqlite3
        import threading

        conn = sqlite3.connect(':memory:', check_same_thread=False)
        conn.execute("""
            CREATE TABLE evidencias_fuente (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                prospecto_id INTEGER NOT NULL,
                senal_id INTEGER NOT NULL,
                hash_contenido TEXT NOT NULL,
                UNIQUE(prospecto_id, senal_id, hash_contenido)
            )
        """)
        lock = threading.Lock()
        executed_sql = []

        class ConcurrentCursor:
            def __init__(self):
                self.lastrowid = 1

            def execute(self, sql, params=None):
                executed_sql.append(sql)
                if 'INSERT IGNORE INTO evidencias_fuente' in sql:
                    with lock:
                        conn.execute(
                            'INSERT OR IGNORE INTO evidencias_fuente (prospecto_id, senal_id, hash_contenido) VALUES (?, ?, ?)',
                            (params[0], params[1], params[8]),
                        )
                        conn.commit()

            def fetchone(self):
                return (1,)

        lead = {
            'ubicacion_local': 'Querétaro',
            'senal_estructurada': {
                'tipo': 'vacante_puesto_puente',
                'titulo': 'Vacante Concurrente',
                'evidencia': {
                    'fuente': 'computrabajo',
                    'categoria_dato': 'hecho_publicado',
                    'url_origen': 'https://example.test/v1',
                    'evidencia_textual': 'Mismo contenido concurrente',
                },
            },
        }

        errors = []
        def worker():
            try:
                ei.persistir_senal_y_evidencia(ConcurrentCursor(), 10, lead)
            except Exception as exc:
                errors.append(exc)

        threads = [threading.Thread(target=worker) for _ in range(8)]
        for t in threads:
            t.start()
        for t in threads:
            t.join()

        self.assertEqual(errors, [])
        self.assertTrue(any('INSERT IGNORE INTO evidencias_fuente' in s for s in executed_sql))
        count = conn.execute('SELECT COUNT(*) FROM evidencias_fuente').fetchone()[0]
        self.assertEqual(count, 1)
        conn.close()


if __name__ == '__main__':
    unittest.main()
