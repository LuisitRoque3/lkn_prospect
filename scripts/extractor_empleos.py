import datetime
import re
import time
import random
import urllib.parse
import requests
from bs4 import BeautifulSoup
from urllib.parse import urlparse
import mysql.connector
from config import (
    DB_CONFIG, CIUDADES, GIROS, PUESTOS_PUENTE,
    TERMINOS_DOLOR_MANUAL, ERPS_CONOCIDOS, ROLES_FISICOS_DESCARTE
)
from extractor_inteligente import (
    obtener_datos_places,
    enriquecer_gratis_primero,
    generar_identidad_empresa,
    es_nombre_puesto_no_verificado,
)

HEADERS_WEB = {
    "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36",
    "Accept-Language": "es-MX,es;q=0.9"
}


def _extraer_salario_y_periodicidad(texto):
    """
    Extrae salario mínimo, máximo y periodicidad explícita desde el texto publicado
    (hecho publicado, sin asumir mensual si no se indica).
    """
    if not texto:
        return None, None, 'desconocida'

    texto_lower = texto.lower()
    periodicidad = 'desconocida'
    if any(k in texto_lower for k in ('mensual', 'al mes', '/mes', 'por mes')):
        periodicidad = 'mensual'
    elif any(k in texto_lower for k in ('quincenal', 'por quincena', '/quincena')):
        periodicidad = 'quincenal'
    elif any(k in texto_lower for k in ('semanal', 'a la semana', '/semana', 'por semana')):
        periodicidad = 'semanal'
    elif any(k in texto_lower for k in ('anual', 'al año', '/año')):
        periodicidad = 'anual'

    matches = re.findall(r'\$\s*([0-9]{1,3}(?:[.,][0-9]{3})+|[0-9]{4,6})', texto)
    valores = []
    for m in matches:
        num_str = m.replace(',', '').replace('.', '')
        try:
            val = int(num_str)
            if 1000 <= val <= 500000:
                valores.append(val)
        except ValueError:
            continue

    if not valores:
        return None, None, periodicidad

    return min(valores), max(valores), periodicidad


def _extraer_sueldo_mensual(texto):
    """Compatibilidad hacia atrás: retorna el monto máximo detectado si existe."""
    _, sal_max, _ = _extraer_salario_y_periodicidad(texto)
    return sal_max


def _extraer_external_id_computrabajo(url_oferta):
    """Extrae el identificador externo de una oferta en Computrabajo si está en la URL."""
    if not url_oferta:
        return None
    path = urlparse(url_oferta).path.rstrip('/')
    if not path:
        return None
    m = re.search(r'-([A-Fa-f0-9]{16,})$', path)
    if m:
        return m.group(1).upper()
    slug = path.split('/')[-1]
    return slug[:180] if slug else None


def _analizar_vacante(titulo, descripcion):
    """
    Analiza la vacante separando hechos detectados (ERP y actividades manuales)
    sin descartar por salario mínimo ni por empresa previamente registrada.
    Solo descarta roles físicos operativos puros cuyo título corresponde a ROLES_FISICOS_DESCARTE.
    """
    texto_completo = f"{titulo} {descripcion}".lower()
    titulo_lower = (titulo or '').lower()

    if any(rol in titulo_lower for rol in ROLES_FISICOS_DESCARTE):
        return False, f"Rol físico operativo descartado ({titulo})", [], []

    dolores = [t for t in TERMINOS_DOLOR_MANUAL if t in texto_completo]
    erps = [e.upper() for e in ERPS_CONOCIDOS if re.search(rf'\b{re.escape(e)}\b', texto_completo)]

    return True, "Viable", list(dict.fromkeys(dolores)), list(dict.fromkeys(erps))


def _obtener_detalle_vacante(url_oferta):
    """Entra a la página de la oferta en Computrabajo para extraer descripción y salario publicado."""
    if not url_oferta:
        return "", None, None, 'desconocida'
    if url_oferta.startswith('/'):
        url_oferta = f"https://mx.computrabajo.com{url_oferta}"
    try:
        resp = requests.get(url_oferta, headers=HEADERS_WEB, timeout=10)
        if resp.status_code != 200:
            return "", None, None, 'desconocida'
        soup = BeautifulSoup(resp.text, 'html.parser')
        desc_elem = soup.select_one('div.box_detail') or soup.select_one('[data-offers-grid-detail]') or soup.find('main')
        texto = desc_elem.get_text(" ", strip=True) if desc_elem else soup.get_text(" ", strip=True)
        sal_min, sal_max, periodicidad = _extraer_salario_y_periodicidad(texto)
        return texto[:4000], sal_min, sal_max, periodicidad
    except Exception:
        return "", None, None, 'desconocida'


def buscar_vacantes_web(giro, ciudad):
    """
    Busca vacantes activas de Puestos Puente en Computrabajo México.
    Conserva salario (sin tope inferior de descarte), periodicidad, external_id,
    descripción, ERPs y actividades manuales detectadas.
    """
    puesto_busqueda = random.choice(PUESTOS_PUENTE)
    print(f"\n[EMPLEOS] Buscando Puesto Puente '{puesto_busqueda}' en '{ciudad}' (Giro ref: {giro})...")

    puesto_slug = urllib.parse.quote(puesto_busqueda.lower().replace(' ', '-'))
    puesto_q = urllib.parse.quote(puesto_busqueda)
    ciudad_q = urllib.parse.quote(ciudad)
    url = f"https://mx.computrabajo.com/trabajo-de-{puesto_slug}?q={puesto_q}&l={ciudad_q}"

    vacantes_viables = []
    try:
        response = requests.get(url, headers=HEADERS_WEB, timeout=15)
        if response.status_code != 200:
            print(f"[-] Computrabajo respondió HTTP {response.status_code}")
            return []

        soup = BeautifulSoup(response.text, 'html.parser')
        job_cards = soup.select('article.box_offer') or soup.find_all('article')

        for card in job_cards[:12]:
            try:
                title_elem = card.select_one('a.js-o-link') or card.find('h2') or card.find('a')
                job_title = title_elem.get_text(strip=True) if title_elem else "Vacante"
                href = title_elem.get('href') if title_elem and title_elem.has_attr('href') else None

                company_elem = (
                    card.select_one('p.fs16 a.fc_base')
                    or card.select_one('a.fc_base')
                    or card.select_one('[offer-grid-article-company]')
                )
                company_name = company_elem.get_text(strip=True) if company_elem else ""

                if (
                    not company_name
                    or len(company_name) <= 2
                    or company_name.lower() == job_title.lower()
                    or any(x in company_name.lower() for x in ["confidencial", "anonim", "importante empresa", "empresa líder"])
                ):
                    continue

                card_text = card.get_text(" ", strip=True)
                sal_min_card, sal_max_card, per_card = _extraer_salario_y_periodicidad(card_text)

                desc, sal_min_det, sal_max_det, per_det = _obtener_detalle_vacante(href)
                sal_min = sal_min_det if sal_min_det is not None else sal_min_card
                sal_max = sal_max_det if sal_max_det is not None else sal_max_card
                periodicidad = per_det if per_det != 'desconocida' else per_card

                viable, motivo, dolores, erps = _analizar_vacante(job_title, desc or card_text)
                if not viable:
                    print(f"   [DESCARTADA] {company_name} | {job_title} -> {motivo}")
                    continue

                url_full = f"https://mx.computrabajo.com{href}" if href and href.startswith('/') else (href or url)
                external_id = _extraer_external_id_computrabajo(url_full)

                vacantes_viables.append({
                    'empresa': company_name,
                    'puesto': job_title,
                    'puesto_puente_categoria': puesto_busqueda,
                    'ciudad': ciudad,
                    'external_id': external_id,
                    'portal': 'computrabajo',
                    'salario_min_mxn': sal_min,
                    'salario_max_mxn': sal_max,
                    'salario_periodicidad': periodicidad,
                    'dolores': dolores,
                    'erps': erps,
                    'descripcion_disponible': (desc or card_text)[:4000],
                    'evidencia_textual': (desc or card_text)[:1500],
                    'url_vacante': url_full,
                    'publicada_en': None,
                })
                time.sleep(0.3)
            except Exception:
                continue
    except Exception as e:
        print(f"[-] Error al consultar Computrabajo: {e}")

    print(f"[EMPLEOS] {len(vacantes_viables)} vacantes estructuradas obtenidas.")
    return vacantes_viables


def _construir_resumen_hecho(emp):
    """Construye resumen estrictamente basado en hechos publicados (sin estimaciones de ahorro)."""
    partes = [f"Vacante publicada: {emp['puesto']}"]
    sal_min = emp.get('salario_min_mxn')
    sal_max = emp.get('salario_max_mxn')
    per = emp.get('salario_periodicidad', 'desconocida')
    if sal_min or sal_max:
        rango = f"${sal_min:,} - ${sal_max:,}" if (sal_min and sal_max and sal_min != sal_max) else f"${(sal_max or sal_min):,}"
        partes.append(f"Salario publicado: {rango} MXN ({per})")
    if emp.get('erps'):
        partes.append(f"ERP mencionado: {', '.join(emp['erps'])}")
    if emp.get('dolores'):
        partes.append(f"Actividades manuales mencionadas: {', '.join(emp['dolores'][:5])}")
    if emp.get('url_vacante'):
        partes.append(f"URL: {emp['url_vacante']}")
    return " | ".join(partes)


def _construir_estimaciones_separadas(emp):
    """
    Calcula estimaciones económicas de referencia SEPARADAS de los hechos publicados.
    Solo se calcula si la periodicidad publicada es explícitamente 'mensual'.
    """
    sal_ref = emp.get('salario_max_mxn') or emp.get('salario_min_mxn')
    if not sal_ref or emp.get('salario_periodicidad') != 'mensual':
        return None
    return {
        "es_estimacion": True,
        "base_salario_mensual_mxn": sal_ref,
        "factor_carga_patronal_ref": 1.36,
        "costo_patronal_anual_estimado_mxn": int(sal_ref * 12 * 1.36),
        "nota": "Estimación orientativa sujeta a confirmación en diagnóstico comercial.",
    }


def _cargar_mapa_empresas_existentes():
    """
    Carga empresas existentes indexadas por identidad_empresa_hash verificable
    (nunca solo por nombre) para reutilizar contacto sin descartar nuevas vacantes
    ni fusionar homónimos o nombres de puesto.
    """
    mapa = {}
    try:
        conn = mysql.connector.connect(**DB_CONFIG)
        cur = conn.cursor(dictionary=True)
        cur.execute("""
            SELECT id, identidad_empresa_hash, estado_identidad, telefono_whatsapp, telefono_fijo_oficina,
                   correo_corporativo, url_origen, ubicacion_local
            FROM prospectos_master
            WHERE identidad_empresa_hash IS NOT NULL
              AND (estado_identidad IS NULL OR estado_identidad != 'no_verificada')
        """)
        for row in cur.fetchall():
            mapa[row['identidad_empresa_hash']] = row
        cur.close()
        conn.close()
    except Exception as e:
        print(f"[-] Error al consultar empresas existentes: {e}")
    return mapa


def motor_empleos_y_enriquecimiento(giro, ciudad):
    """
    Busca vacantes de Puestos Puente, conserva SIEMPRE las señales/vacantes aunque la
    empresa ya exista o no tenga teléfono, reutiliza contacto previo solo por identidad
    verificable y enriquece gratis antes de Google Places.
    """
    empresas_contratando = buscar_vacantes_web(giro, ciudad)
    leads_enriquecidos = []
    empresas_existentes = _cargar_mapa_empresas_existentes()

    for emp in empresas_contratando:
        nombre_empresa = emp['empresa']
        identidad_preliminar = generar_identidad_empresa(nombre_empresa, ciudad, '')
        existente = empresas_existentes.get(identidad_preliminar) if identidad_preliminar else None

        telefono = None
        correo = 'N/A'
        web = 'N/A'
        direccion = ciudad

        if existente:
            # Reutilizar datos de contacto conocidos sin descartar la nueva vacante
            telefono = existente.get('telefono_whatsapp') or existente.get('telefono_fijo_oficina')
            correo = existente.get('correo_corporativo') or 'N/A'
            web = existente.get('url_origen') or 'N/A'
            direccion = existente.get('ubicacion_local') or ciudad
            print(f"[ENRIQUECER] Empresa existente '{nombre_empresa}': conservando nueva vacante sin re-consultar APIs.")
        else:
            # 1. Fuentes gratuitas primero (MexicoPymes + sitio web oficial)
            gratis = enriquecer_gratis_primero(nombre_empresa, ciudad)
            telefono = gratis.get('telefono')
            correo = gratis.get('correo', 'N/A')
            web = gratis.get('web', 'N/A')

            # 2. Solo si sigue sin teléfono, consultar Google Places (con tope diario fail-closed)
            if not telefono:
                print(f"[ENRIQUECER] Sin teléfono gratis para '{nombre_empresa}', consultando Google Places...")
                query = f"{nombre_empresa} {ciudad}"
                try:
                    results, _ = obtener_datos_places(query, max_results=1)
                    if results:
                        best_match = results[0]
                        telefono = best_match.get('formatted_phone_number') or telefono
                        web = best_match.get('website') or web
                        direccion = best_match.get('formatted_address', ciudad)
                    time.sleep(0.35)
                except Exception as e:
                    print(f"[-] Error enriqueciendo {nombre_empresa}: {e}")

        # NO descartar empresas sin teléfono: se conservan con identidad verificable o no_verificada
        dominio = (
            urlparse(web if web.startswith('http') else f"https://{web}").netloc.replace('www.', '')
            if web and web != 'N/A' else 'N/A'
        )
        identidad = generar_identidad_empresa(nombre_empresa, direccion, dominio)
        estado_identidad = (
            'no_verificada' if es_nombre_puesto_no_verificado(nombre_empresa)
            else ('verificada' if (dominio != 'N/A' or telefono) else 'parcial')
        )

        resumen_hecho = _construir_resumen_hecho(emp)
        estimaciones = _construir_estimaciones_separadas(emp)

        leads_enriquecidos.append({
            'empresa': nombre_empresa,
            'identidad_empresa_hash': identidad,
            'estado_identidad': estado_identidad,
            'giro_negocio': giro,
            'director_nombre': 'Jefe de Área / Operaciones',
            'correo_corporativo': correo,
            'telefono_whatsapp': telefono,
            'tamano_estimado': 'Mediana (Puesto Puente)',
            'ubicacion_local': direccion,
            'url_origen': dominio,
            'fuente_descubrimiento': 'empleo',
            'vacantes_activas': 1,
            'puestos_buscados': emp['puesto'],
            'tamano_empresa': 'Contratando',
            'origen_detalles': resumen_hecho,
            'senal_estructurada': {
                'tipo': 'vacante_puesto_puente',
                'titulo': f"Vacante: {emp['puesto']}",
                'resumen_hecho': resumen_hecho,
                'inferencias_extractor': {
                    'puesto_puente_categoria': emp['puesto_puente_categoria'],
                    'erps_mencionados': emp['erps'],
                    'actividades_manuales_detectadas': emp['dolores'],
                },
                'estimaciones_economicas': estimaciones,
                'vacante': {
                    'external_id': emp['external_id'],
                    'portal': emp['portal'],
                    'titulo_puesto': emp['puesto'],
                    'puesto_puente_categoria': emp['puesto_puente_categoria'],
                    'ciudad': emp['ciudad'],
                    'url_original': emp['url_vacante'],
                    'descripcion_disponible': emp['descripcion_disponible'],
                    'publicada_en': emp['publicada_en'],
                    'salario_min_mxn': emp['salario_min_mxn'],
                    'salario_max_mxn': emp['salario_max_mxn'],
                    'salario_periodicidad': emp['salario_periodicidad'],
                    'erps_mencionados': emp['erps'],
                    'actividades_manuales_detectadas': emp['dolores'],
                    'vigencia_estado': 'activa',
                },
                'evidencia': {
                    'fuente': 'computrabajo',
                    'categoria_dato': 'hecho_publicado',
                    'url_origen': emp['url_vacante'],
                    'evidencia_textual': emp['evidencia_textual'],
                    'payload_resumen': {
                        'titulo_puesto': emp['puesto'],
                        'salario_min_mxn': emp['salario_min_mxn'],
                        'salario_max_mxn': emp['salario_max_mxn'],
                        'salario_periodicidad': emp['salario_periodicidad'],
                        'erps_mencionados': emp['erps'],
                        'actividades_manuales_detectadas': emp['dolores'],
                    },
                },
            },
        })
        print(f"[ENRIQUECER] [+] Señal lista: {nombre_empresa} | Puesto: {emp['puesto']} | Tel: {telefono or 'Sin teléfono'}")

    return leads_enriquecidos


if __name__ == "__main__":
    import sys
    import os
    sys.path.append(os.path.dirname(os.path.abspath(__file__)))
    from extractor_inteligente import persistir_leads

    print("[*] Iniciando Extractor de Señales / Puestos Puente (Fase 1)...")
    giro_aleatorio = random.choice(GIROS)
    ciudad_aleatoria = random.choice(CIUDADES)

    leads = motor_empleos_y_enriquecimiento(giro_aleatorio, ciudad_aleatoria)
    persistir_leads(leads)
