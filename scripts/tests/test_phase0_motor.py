import json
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

# Permitir ejecutar pruebas unitarias aunque mysql-connector / bs4 / requests no estén instalados en CI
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

import extractor_inteligente as ei
import orquestador as orq


class Phase0MotorTest(unittest.TestCase):
    def test_cron_without_active_configs_records_omitted_and_does_not_extract(self):
        with patch.object(sys, 'argv', ['orquestador.py']), \
             patch.object(orq, 'obtener_configuraciones_activas', return_value=[]), \
             patch.object(orq, 'ejecutar_extraccion_para_combinacion') as mock_exec, \
             patch.object(orq, 'registrar_ejecucion_omitida') as mock_omit, \
             patch.object(orq, 'actualizar_estado_motor') as mock_status:
            orq.main()

            mock_exec.assert_not_called()
            mock_omit.assert_called_once()
            mock_status.assert_any_call("omitido")

    def test_google_places_quota_enforces_limit_and_fails_closed_on_corrupt_or_unwritable(self):
        with tempfile.TemporaryDirectory() as tmpdir:
            quota_path = os.path.join(tmpdir, 'google_places_quota.json')

            with patch.object(ei, '_ruta_cuota_places', return_value=quota_path), \
                 patch.object(ei, 'MAX_GOOGLE_PLACES_CALLS_DIA', 2):
                self.assertTrue(ei._verificar_y_consumir_cuota_places())
                self.assertTrue(ei._verificar_y_consumir_cuota_places())
                self.assertFalse(ei._verificar_y_consumir_cuota_places())

                # Archivo corrupto -> fail-closed
                with open(quota_path, 'w', encoding='utf-8') as f:
                    f.write('{corrupt-json')
                self.assertFalse(ei._verificar_y_consumir_cuota_places())

            # Ruta inexistente / no escribible -> fail-closed
            bad_path = os.path.join(tmpdir, 'no_existe_dir', 'nested', 'quota.json')
            with patch.object(ei, '_ruta_cuota_places', return_value=bad_path):
                self.assertFalse(ei._verificar_y_consumir_cuota_places())

    def test_google_places_quota_concurrency_respects_hard_limit(self):
        with tempfile.TemporaryDirectory() as tmpdir:
            quota_path = os.path.join(tmpdir, 'google_places_quota.json')
            results = []
            lock = threading.Lock()

            def worker():
                ok = ei._verificar_y_consumir_cuota_places()
                with lock:
                    results.append(ok)

            with patch.object(ei, '_ruta_cuota_places', return_value=quota_path), \
                 patch.object(ei, 'MAX_GOOGLE_PLACES_CALLS_DIA', 5):
                threads = [threading.Thread(target=worker) for _ in range(15)]
                for t in threads:
                    t.start()
                for t in threads:
                    t.join()

            self.assertEqual(results.count(True), 5)
            self.assertEqual(results.count(False), 10)
            with open(quota_path, 'r', encoding='utf-8') as f:
                data = json.load(f)
            self.assertEqual(data['llamadas'], 5)

    # --- Validación exhaustiva de identidad_empresa_hash (Fase 0.1 punto 4) ---

    def test_identity_distinct_companies_with_same_name_differ_by_domain_or_location(self):
        h_dom_a = ei.generar_identidad_empresa("Logística Integral", "Monterrey, NL", "logisticaintegral-mty.mx")
        h_dom_b = ei.generar_identidad_empresa("Logística Integral", "Guadalajara, Jal", "logisticaintegral-gdl.mx")
        self.assertIsNotNone(h_dom_a)
        self.assertNotEqual(h_dom_a, h_dom_b)

        h_loc_a = ei.generar_identidad_empresa("Logística Integral", "Monterrey, NL", "N/A")
        h_loc_b = ei.generar_identidad_empresa("Logística Integral", "Guadalajara, Jal", "N/A")
        self.assertNotEqual(h_loc_a, h_loc_b)

    def test_identity_branches_sharing_domain(self):
        # Sucursales con razón/nombre de sucursal distinto comparten dominio -> hashes distintos
        h_suc_mty = ei.generar_identidad_empresa("Grupo Alfa Sucursal Monterrey", "Monterrey", "https://www.grupoalfa.mx/mty")
        h_suc_gdl = ei.generar_identidad_empresa("Grupo Alfa Sucursal Guadalajara", "Guadalajara", "https://grupoalfa.mx/gdl")
        self.assertNotEqual(h_suc_mty, h_suc_gdl)

        # Misma razón social y mismo dominio -> mismo hash de matriz
        h_mat_1 = ei.generar_identidad_empresa("Grupo Alfa SA de CV", "Monterrey", "https://www.grupoalfa.mx")
        h_mat_2 = ei.generar_identidad_empresa("grupo alfa sa de cv", "Guadalajara", "grupoalfa.mx/contacto")
        self.assertEqual(h_mat_1, h_mat_2)

    def test_identity_remains_stable_when_phone_changes(self):
        # La identidad empresarial no depende del teléfono
        h_tel_viejo = ei.generar_identidad_empresa("Aceros del Bajío SA", "Querétaro", "acerosbajio.com.mx")
        h_tel_nuevo = ei.generar_identidad_empresa("Aceros del Bajío SA", "Querétaro", "https://www.acerosbajio.com.mx")
        self.assertEqual(h_tel_viejo, h_tel_nuevo)
        self.assertEqual(len(h_tel_viejo), 64)

    def test_identity_preserves_companies_without_phone(self):
        h = ei.generar_identidad_empresa("Constructora Horizonte", "San Luis Potosí", "horizontemx.com")
        self.assertIsNotNone(h)
        self.assertEqual(len(h), 64)

    def test_identity_marks_job_title_company_names_as_unverified_none(self):
        for puesto_como_empresa in [
            "Coordinador Logístico",
            "Auxiliar de compras",
            "Asesor de ventas",
            "Administrativo logística",
            "Controlador de inventarios",
            "Chofer repartidor",
        ]:
            self.assertTrue(ei.es_nombre_puesto_no_verificado(puesto_como_empresa), puesto_como_empresa)
            self.assertIsNone(
                ei.generar_identidad_empresa(puesto_como_empresa, "Querétaro", "N/A"),
                f"Debió retornar None para '{puesto_como_empresa}'"
            )

        # Razones sociales reales no deben marcarse como puesto
        self.assertFalse(ei.es_nombre_puesto_no_verificado("Transportes del Norte SA de CV"))
        self.assertFalse(ei.es_nombre_puesto_no_verificado("Grupo Industrial Querétaro"))

    def test_identity_repeated_and_concurrent_executions_are_deterministic(self):
        hashes = []
        lock = threading.Lock()

        def worker():
            h = ei.generar_identidad_empresa("  Empaques   Modernos SA ", "Puebla", "https://www.empaquesmodernos.mx/")
            with lock:
                hashes.append(h)

        threads = [threading.Thread(target=worker) for _ in range(20)]
        for t in threads:
            t.start()
        for t in threads:
            t.join()

        self.assertEqual(len(hashes), 20)
        self.assertEqual(len(set(hashes)), 1)
        self.assertIsNotNone(hashes[0])


if __name__ == '__main__':
    unittest.main()
