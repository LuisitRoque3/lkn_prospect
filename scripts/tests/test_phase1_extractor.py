import os
import sys
import tempfile
import threading
import types
import unittest
from unittest import mock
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

    def test_computrabajo_url_builder_and_geographic_validation(self):
        url_qro = ee._construir_url_computrabajo('Auxiliar de compras', 'Querétaro')
        self.assertEqual(url_qro, 'https://mx.computrabajo.com/trabajo-de-auxiliar-de-compras-en-queretaro')

        ok_qro, _ = ee._ubicacion_compatible('Corregidora, Querétaro', 'Querétaro')
        bad_cdmx, _ = ee._ubicacion_compatible('Cuauhtémoc, Ciudad de México', 'Querétaro')
        bad_edomex, _ = ee._ubicacion_compatible('Naucalpan de Juárez, Estado de México', 'Querétaro')
        ok_override, _ = ee._ubicacion_compatible('Cuauhtémoc, Ciudad de México', 'Querétaro', permitir_otra_region=True)

        self.assertTrue(ok_qro)
        self.assertFalse(bad_cdmx)
        self.assertFalse(bad_edomex)
        self.assertTrue(ok_override)

    def test_structured_json_ld_extraction_and_absent_description_semantics(self):
        html_json_ld = """
        <html><head>
        <script type="application/ld+json">
        {
          "@context": "https://schema.org/",
          "@graph": [{
            "@type": "JobPosting",
            "title": "Auxiliar de compras",
            "datePosted": "2026-11-25",
            "description": "<p>Funciones: Captura de folios y reportes diarios en Excel avanzado y tablas dinámicas.</p><p>Requisitos: Uso de SAP y conciliación de facturas.</p>",
            "jobLocation": {"@type": "Place", "address": {"addressLocality": "El Marqués", "addressRegion": "Querétaro"}},
            "baseSalary": {"@type": "MonetaryAmount", "value": {"minValue": 16000, "maxValue": 19000, "unitText": "MONTH"}},
            "hiringOrganization": {"@type": "Organization", "name": "Industrias Marqués SA"}
          }]
        }
        </script>
        </head><body><div class="box_detail">Ya aplicaste a esta oferta</div></body></html>
        """
        class _MiniNode:
            def __init__(self, text='', raw_html=''):
                self.string = text
                self._text = text
                self._raw = raw_html
            def get_text(self, sep=' ', strip=False):
                import re
                cleaned = re.sub(r'<[^>]+>', sep, self._raw or self._text)
                cleaned = re.sub(r'\s+', ' ', cleaned)
                return cleaned.strip() if strip else cleaned

        class _MiniSoup:
            def __init__(self, html_str, parser='html.parser'):
                self._html = html_str
            def find_all(self, tag, type=None):
                import re
                if tag == 'script' and type == 'application/ld+json':
                    matches = re.findall(r'<script[^>]*application/ld\+json[^>]*>(.*?)</script>', self._html, re.S | re.I)
                    return [_MiniNode(text=m) for m in matches]
                return []
            def select(self, sel):
                return []
            def get_text(self, sep=' ', strip=False):
                return _MiniNode(raw_html=self._html).get_text(sep, strip)

        fake_resp = mock.MagicMock(status_code=200, text=html_json_ld)
        soup_patch = mock.patch('extractor_empleos.BeautifulSoup', _MiniSoup) if isinstance(ee.BeautifulSoup, MagicMock) else mock.MagicMock()
        with mock.patch('extractor_empleos.requests.get', return_value=fake_resp), soup_patch:
            det = ee._obtener_detalle_vacante('/ofertas-de-trabajo/oferta-demo-ABCDEF1234567890')

        self.assertEqual(det['calidad_extraccion'], 'completa')
        self.assertEqual(det['fuente_detalle'], 'json_ld')
        self.assertFalse(det['descripcion_ausente'])
        self.assertEqual(det['ubicacion_vacante'], 'El Marqués, Querétaro')
        self.assertEqual(det['fecha_publicacion'], '2026-11-25')
        self.assertEqual(det['salario_min_mxn'], 16000)
        self.assertEqual(det['salario_max_mxn'], 19000)
        self.assertEqual(det['salario_periodicidad'], 'mensual')

        viable, _, dolores, erps = ee._analizar_vacante('Auxiliar de compras', det['texto'], det['calidad_extraccion'], det['descripcion_ausente'])
        self.assertTrue(viable)
        self.assertIn('excel avanzado', dolores)
        self.assertIn('SAP', erps)

        # Descripción ausente -> no se interpreta como ausencia real de actividades manuales
        with mock.patch('extractor_empleos.requests.get', side_effect=RuntimeError('timeout')):
            det_ausente = ee._obtener_detalle_vacante('/ofertas-de-trabajo/sin-detalle', card_text='Auxiliar de compras Querétaro')
        self.assertEqual(det_ausente['calidad_extraccion'], 'parcial')
        self.assertTrue(det_ausente['descripcion_ausente'])
        v2, motivo2, d2, e2 = ee._analizar_vacante('Auxiliar de compras', det_ausente['texto'], det_ausente['calidad_extraccion'], det_ausente['descripcion_ausente'])
        self.assertTrue(v2)
        self.assertIn('pendiente de diagnóstico', motivo2)
        self.assertEqual(d2, [])

    def test_intermediary_classification_does_not_discard_agencies(self):
        self.assertEqual(ee._clasificar_empleador('ManpowerGroup'), 'agencia_reclutamiento')
        self.assertEqual(ee._clasificar_empleador('Importante empresa del sector'), 'empleador_final_desconocido')
        self.assertEqual(ee._clasificar_empleador('Logística Industrial Bajío SA'), 'empleador_directo')

    def test_in_run_enrichment_cache_exhausted_places_and_multi_vacancy_persistence(self):
        vacantes_mock = [
            {
                'empresa': 'ManpowerGroup',
                'puesto': 'Analista Comercial',
                'puesto_puente_categoria': 'Analista de cobranza',
                'ciudad': 'Querétaro',
                'ubicacion_vacante': 'Querétaro, Querétaro',
                'external_id': 'EXT1',
                'portal': 'computrabajo',
                'salario_min_mxn': 18000,
                'salario_max_mxn': 18000,
                'salario_periodicidad': 'mensual',
                'dolores': ['excel avanzado'],
                'erps': ['SAP'],
                'funciones': [],
                'requisitos': [],
                'calidad_extraccion': 'completa',
                'fuente_detalle': 'json_ld',
                'descripcion_ausente': False,
                'tipo_empleador': 'agencia_reclutamiento',
                'descripcion_disponible': 'Excel avanzado y SAP',
                'evidencia_textual': 'Excel avanzado y SAP',
                'url_vacante': 'https://mx.computrabajo.com/ofertas/1',
                'publicada_en': '2026-11-26',
            },
            {
                'empresa': 'ManpowerGroup',
                'puesto': 'Analista Administrativo',
                'puesto_puente_categoria': 'Analista de cobranza',
                'ciudad': 'Querétaro',
                'ubicacion_vacante': 'Querétaro, Querétaro',
                'external_id': 'EXT2',
                'portal': 'computrabajo',
                'salario_min_mxn': None,
                'salario_max_mxn': None,
                'salario_periodicidad': 'desconocida',
                'dolores': [],
                'erps': [],
                'funciones': [],
                'requisitos': [],
                'calidad_extraccion': 'parcial',
                'fuente_detalle': 'tarjeta',
                'descripcion_ausente': True,
                'tipo_empleador': 'agencia_reclutamiento',
                'descripcion_disponible': 'Tarjeta',
                'evidencia_textual': 'Tarjeta',
                'url_vacante': 'https://mx.computrabajo.com/ofertas/2',
                'publicada_en': None,
            },
            {
                'empresa': 'Empresa Sin Teléfono QRO',
                'puesto': 'Auxiliar de compras',
                'puesto_puente_categoria': 'Auxiliar de compras',
                'ciudad': 'Querétaro',
                'ubicacion_vacante': 'Corregidora, Querétaro',
                'external_id': 'EXT3',
                'portal': 'computrabajo',
                'salario_min_mxn': 12000,
                'salario_max_mxn': 14000,
                'salario_periodicidad': 'mensual',
                'dolores': ['reportes diarios'],
                'erps': [],
                'funciones': [],
                'requisitos': [],
                'calidad_extraccion': 'completa',
                'fuente_detalle': 'html_detalle',
                'descripcion_ausente': False,
                'tipo_empleador': 'empleador_directo',
                'descripcion_disponible': 'Reportes diarios',
                'evidencia_textual': 'Reportes diarios',
                'url_vacante': 'https://mx.computrabajo.com/ofertas/3',
                'publicada_en': None,
            },
        ]

        # Simular 1 llamada Places exitosa para ManpowerGroup y cuota agotada ([]) para la segunda empresa
        places_side_effect = [
            ([{'formatted_phone_number': '442 111 2233', 'website': 'https://manpower.com.mx', 'formatted_address': 'Querétaro, Qro.'}], None),
            ([], None),
        ]
        with mock.patch('extractor_empleos.buscar_vacantes_web', return_value=vacantes_mock), \
             mock.patch('extractor_empleos._cargar_mapa_empresas_existentes', return_value={'por_hash': {}, 'por_nombre': {}}), \
             mock.patch('extractor_empleos.enriquecer_gratis_primero', return_value={'telefono': None, 'correo': 'N/A', 'web': 'N/A'}), \
             mock.patch('extractor_empleos.obtener_datos_places', side_effect=places_side_effect) as mock_places:
            leads = ee.motor_empleos_y_enriquecimiento('distribuidores mayoristas', 'Querétaro')

        # 1) ManpowerGroup se enriqueció UNA sola vez (2 llamadas Places totales: 1 ManpowerGroup + 1 Empresa Sin Teléfono)
        self.assertEqual(mock_places.call_count, 2)
        # 2) Se conservan las 3 vacantes (2 de ManpowerGroup con mismo hash/teléfono + 1 sin teléfono)
        self.assertEqual(len(leads), 3)
        self.assertEqual(leads[0]['identidad_empresa_hash'], leads[1]['identidad_empresa_hash'])
        self.assertEqual(leads[0]['telefono_whatsapp'], '442 111 2233')
        self.assertEqual(leads[1]['telefono_whatsapp'], '442 111 2233')
        self.assertIsNone(leads[2]['telefono_whatsapp'])

        # 3) persistir_leads_con_reporte NO aplasta la segunda vacante de la misma empresa
        fake_cursor = mock.MagicMock()
        fake_cursor.fetchone.return_value = (101,)
        fake_cursor.lastrowid = 101
        fake_conn = mock.MagicMock()
        fake_conn.cursor.return_value = fake_cursor

        with mock.patch('extractor_inteligente._hay_reinicio_comercial_activo', return_value=False), \
             mock.patch('extractor_inteligente.enriquecer_con_mexicopymes', return_value={}), \
             mock.patch('extractor_inteligente.escanear_sitio_web_oficial', return_value={}), \
             mock.patch('extractor_inteligente.mysql.connector.connect', return_value=fake_conn):
            total, nuevos, errores = ei.persistir_leads_con_reporte(leads)

        self.assertEqual(total, 3)
        self.assertEqual(nuevos, 3)
        self.assertEqual(errores, [])
        self.assertEqual(fake_conn.commit.call_count, 3)

    def test_mexicopymes_rejects_unrelated_profile_and_shared_phone_does_not_merge_companies(self):
        # 1. MexicoPymes devuelve un enlace genérico no coincidente -> debe descartarse (no devolver teléfono ajeno)
        self.assertFalse(ei._coincidencia_empresa_mexicopymes('CREMERIAS FORASTERO', 'SERVICIO DE TRANSPORTE SIN NOMBRE'))
        self.assertTrue(ei._coincidencia_empresa_mexicopymes('CREMERIAS FORASTERO', 'CREMERIAS FORASTERO SA DE CV'))

        # 2. Teléfono compartido entre dos empresas distintas: no fusiona identidades,
        # no lo habilita como contacto confirmado y conserva ambas empresas y vacantes.
        leads_compartido = [
            {
                'empresa': 'Cremerías Forastero SA',
                'ubicacion_local': 'Querétaro',
                'telefono_whatsapp': '524499969232',
                'correo_corporativo': 'N/A',
                'url_origen': 'N/A',
                'giro_negocio': 'Alimentos',
                'director_nombre': 'Jefe de Área',
                'tamano_estimado': 'Mediana',
                'fuente_descubrimiento': 'empleo',
                'vacantes_activas': 1,
                'puestos_buscados': 'Auxiliar de compras',
                'tamano_empresa': 'Contratando',
                'origen_detalles': 'Vacante 1',
                'senal_estructurada': {
                    'tipo': 'vacante_puesto_puente',
                    'titulo': 'Vacante: Auxiliar de compras',
                    'inferencias_extractor': {},
                    'vacante': {'portal': 'computrabajo', 'external_id': 'V1', 'titulo_puesto': 'Auxiliar de compras'},
                    'evidencia': {'fuente': 'computrabajo', 'categoria_dato': 'hecho_publicado', 'evidencia_textual': 'V1'},
                },
            },
            {
                'empresa': 'Biotecnología Pecuaria SA',
                'ubicacion_local': 'Querétaro',
                'telefono_whatsapp': '524499969232',
                'correo_corporativo': 'N/A',
                'url_origen': 'N/A',
                'giro_negocio': 'Agroindustria',
                'director_nombre': 'Jefe de Área',
                'tamano_estimado': 'Mediana',
                'fuente_descubrimiento': 'empleo',
                'vacantes_activas': 1,
                'puestos_buscados': 'Auxiliar de compras',
                'tamano_empresa': 'Contratando',
                'origen_detalles': 'Vacante 2',
                'senal_estructurada': {
                    'tipo': 'vacante_puesto_puente',
                    'titulo': 'Vacante: Auxiliar de compras',
                    'inferencias_extractor': {},
                    'vacante': {'portal': 'computrabajo', 'external_id': 'V2', 'titulo_puesto': 'Auxiliar de compras'},
                    'evidencia': {'fuente': 'computrabajo', 'categoria_dato': 'hecho_publicado', 'evidencia_textual': 'V2'},
                },
            },
        ]

        fake_cursor = MagicMock()
        fake_cursor.fetchone.return_value = None
        fake_cursor.lastrowid = 201
        fake_conn = MagicMock()
        fake_conn.cursor.return_value = fake_cursor

        with patch('extractor_inteligente._hay_reinicio_comercial_activo', return_value=False), \
             patch('extractor_inteligente.enriquecer_con_mexicopymes', return_value={}), \
             patch('extractor_inteligente.escanear_sitio_web_oficial', return_value={}), \
             patch('extractor_inteligente.mysql.connector.connect', return_value=fake_conn):
            total, nuevos, errores = ei.persistir_leads_con_reporte(leads_compartido)

        self.assertEqual(total, 2)
        self.assertEqual(nuevos, 2)
        self.assertEqual(errores, [])
        self.assertIsNone(leads_compartido[0]['telefono_whatsapp'])
        self.assertIsNone(leads_compartido[1]['telefono_whatsapp'])
        self.assertFalse(leads_compartido[0]['contacto_verificado'])
        self.assertFalse(leads_compartido[1]['contacto_verificado'])
        self.assertNotEqual(leads_compartido[0]['identidad_empresa_hash'], leads_compartido[1]['identidad_empresa_hash'])


if __name__ == '__main__':
    unittest.main()
