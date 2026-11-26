import datetime
import json
import re
import time
import random
import unicodedata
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

REGION_ALIASES = {
    "queretaro": ["queretaro", "santiago de queretaro", "corregidora", "el marques", "san juan del rio", "santa rosa jauregui", "juriquilla"],
    "cdmx": ["ciudad de mexico", "cdmx", "distrito federal", "cuauhtemoc", "benito juarez", "miguel hidalgo", "alvaro obregon", "coyoacan", "azcapotzalco", "iztapalapa", "tlalpan"],
    "ciudad de mexico": ["ciudad de mexico", "cdmx", "distrito federal", "cuauhtemoc", "benito juarez", "miguel hidalgo", "alvaro obregon", "coyoacan", "azcapotzalco", "iztapalapa", "tlalpan"],
    "monterrey": ["monterrey", "nuevo leon", "san pedro garza garcia", "san nicolas", "guadalupe", "apodaca", "santa catarina", "escobedo"],
    "guadalajara": ["guadalajara", "jalisco", "zapopan", "tlaquepaque", "tonala", "tlajomulco"],
    "puebla": ["puebla", "san andres cholula", "san pedro cholula", "atlixco", "cuautlancingo"],
    "leon": ["leon", "guanajuato", "silao"],
    "tijuana": ["tijuana", "baja california", "rosarito"],
    "toluca": ["toluca", "metepec", "lerma", "estado de mexico"],
    "san luis potosi": ["san luis potosi", "soledad de graciano sanchez"],
    "merida": ["merida", "yucatan", "kanasin"],
    "aguascalientes": ["aguascalientes"],
    "saltillo": ["saltillo", "ramos arizpe", "coahuila"],
    "hermosillo": ["hermosillo", "sonora"],
    "mexicali": ["mexicali", "baja california"],
    "culiacan": ["culiacan", "sinaloa"],
    "chihuahua": ["chihuahua"],
}

CIUDAD_SLUG_MAP = {
    "cdmx": "ciudad-de-mexico",
    "df": "ciudad-de-mexico",
}

AGENCIAS_RECLUTAMIENTO_KEYWORDS = (
    "manpower", "adecco", "randstad", "kelly services", "michael page", "pagegroup",
    "robert half", "hays", "human quality", "grupo human", "talento humano",
    "reclutamiento", "headhunter", "headhunting", "outsourcing", "consultoria en rh",
    "recursos humanos", "staffing",
)

EMPLEADOR_DESCONOCIDO_KEYWORDS = (
    "confidencial", "anonim", "importante empresa", "empresa lider", "empresa líder",
    "reservado", "nombre oculto",
)


def _normalizar_texto(texto):
    """Normaliza texto removiendo acentos y colapsando espacios en minúsculas."""
    if not texto:
        return ""
    sin_acentos = unicodedata.normalize("NFKD", str(texto)).encode("ascii", "ignore").decode("ascii")
    return re.sub(r"\s+", " ", sin_acentos.lower()).strip()


def _slugify_computrabajo(texto):
    """Convierte un término o ciudad al slug URL usado por Computrabajo MX."""
    norm = _normalizar_texto(texto)
    if norm in CIUDAD_SLUG_MAP:
        return CIUDAD_SLUG_MAP[norm]
    slug = re.sub(r"[^a-z0-9]+", "-", norm).strip("-")
    return slug


def _construir_url_computrabajo(puesto_busqueda, ciudad):
    """Construye la URL con segmento geográfico explícito `/trabajo-de-{puesto}-en-{ciudad}`."""
    puesto_slug = _slugify_computrabajo(puesto_busqueda)
    ciudad_slug = _slugify_computrabajo(ciudad)
    return f"https://mx.computrabajo.com/trabajo-de-{puesto_slug}-en-{ciudad_slug}"


def _ubicacion_compatible(ubicacion_publicada, ciudad_objetivo, permitir_otra_region=False):
    """
    Valida individualmente si la ubicación publicada de una vacante pertenece a la región solicitada.
    Evita aceptar vacantes de CDMX/Edomex cuando se solicita Querétaro u otra plaza.
    """
    if permitir_otra_region or not ciudad_objetivo:
        return True, "Región libre"

    objetivo_norm = _normalizar_texto(ciudad_objetivo)
    pub_norm = _normalizar_texto(ubicacion_publicada)
    if not pub_norm:
        return False, "Ubicación publicada ausente"

    alias_permitidos = REGION_ALIASES.get(objetivo_norm, [objetivo_norm])
    if any(re.search(rf"\b{re.escape(alias)}\b", pub_norm) for alias in alias_permitidos):
        return True, "Ubicación compatible"

    return False, f"Ubicación fuera de región ({ubicacion_publicada} != {ciudad_objetivo})"


def _clasificar_empleador(nombre_empresa, texto_vacante=""):
    """
    Clasifica preliminarmente el anunciante entre:
    - empleador_directo
    - agencia_reclutamiento
    - empleador_final_desconocido
    Sin descartar automáticamente intermediarios.
    """
    nombre_norm = _normalizar_texto(nombre_empresa)
    texto_norm = _normalizar_texto(texto_vacante)

    if any(k in nombre_norm for k in EMPLEADOR_DESCONOCIDO_KEYWORDS):
        return "empleador_final_desconocido"
    if any(k in nombre_norm for k in AGENCIAS_RECLUTAMIENTO_KEYWORDS):
        return "agencia_reclutamiento"
    if any(p in texto_norm for p in ("para nuestro cliente", "importante empresa del sector solicita", "cliente solicita")):
        return "agencia_reclutamiento"
    return "empleador_directo"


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


def _buscar_jobposting_en_obj(obj):
    """Busca recursivamente un nodo @type == 'JobPosting' en JSON-LD (@graph, listas o dicts)."""
    if isinstance(obj, dict):
        tipo = obj.get('@type')
        if tipo == 'JobPosting' or (isinstance(tipo, list) and 'JobPosting' in tipo):
            return obj
        if '@graph' in obj:
            found = _buscar_jobposting_en_obj(obj['@graph'])
            if found:
                return found
        for v in obj.values():
            if isinstance(v, (dict, list)):
                found = _buscar_jobposting_en_obj(v)
                if found:
                    return found
    elif isinstance(obj, list):
        for item in obj:
            found = _buscar_jobposting_en_obj(item)
            if found:
                return found
    return None


def _extraer_json_ld_jobposting(soup):
    """Extrae datos estructurados Schema.org JobPosting si están presentes en la página."""
    for script in soup.find_all('script', type='application/ld+json'):
        raw = (script.string or script.get_text() or '').strip()
        if not raw:
            continue
        try:
            data = json.loads(raw)
        except Exception:
            continue
        jp = _buscar_jobposting_en_obj(data)
        if jp:
            return jp
    return None


def _extraer_secciones_descripcion(texto):
    """Extrae listas breves de funciones y requisitos cuando aparecen en el texto de la vacante."""
    funciones = []
    requisitos = []
    if not texto:
        return funciones, requisitos

    lineas = [re.sub(r"\s+", " ", ln).strip(" -•*\t") for ln in re.split(r"[\n\r]+|(?<=[.;])\s+", texto)]
    modo = None
    for ln in lineas:
        if len(ln) < 6:
            continue
        low = ln.lower()
        if any(k in low for k in ("funciones", "responsabilidades", "actividades a realizar", "objetivo del puesto")):
            modo = "funciones"
            continue
        if any(k in low for k in ("requisitos", "perfil", "escolaridad", "conocimientos", "experiencia requerida")):
            modo = "requisitos"
            continue
        if modo == "funciones" and len(funciones) < 6:
            funciones.append(ln[:180])
        elif modo == "requisitos" and len(requisitos) < 6:
            requisitos.append(ln[:180])
    return funciones, requisitos


def _parsear_salario_jobposting(base_salary):
    """Extrae salario y periodicidad desde baseSalary de Schema.org JobPosting."""
    if not isinstance(base_salary, dict):
        return None, None, 'desconocida'
    val_obj = base_salary.get('value')
    sal_min = sal_max = None
    unit_text = ''
    if isinstance(val_obj, dict):
        unit_text = str(val_obj.get('unitText') or '').upper()
        vmin = val_obj.get('minValue') or val_obj.get('value')
        vmax = val_obj.get('maxValue') or val_obj.get('value')
        try:
            sal_min = int(float(vmin)) if vmin is not None else None
            if sal_min is not None and sal_min <= 0:
                sal_min = None
        except (TypeError, ValueError):
            sal_min = None
        try:
            sal_max = int(float(vmax)) if vmax is not None else sal_min
            if sal_max is not None and sal_max <= 0:
                sal_max = sal_min
        except (TypeError, ValueError):
            sal_max = sal_min
    unit_map = {
        'MONTH': 'mensual',
        'WEEK': 'semanal',
        'YEAR': 'anual',
        'DAY': 'diaria',
        'HOUR': 'desconocida',
    }
    periodicidad = unit_map.get(unit_text, 'desconocida') if (sal_min or sal_max) else 'desconocida'
    return sal_min, sal_max, periodicidad


def _extraer_ubicacion_jobposting(job_location):
    """Construye texto de ubicación desde jobLocation de Schema.org JobPosting."""
    loc = job_location[0] if isinstance(job_location, list) and job_location else job_location
    if not isinstance(loc, dict):
        return ""
    addr = loc.get('address') if isinstance(loc.get('address'), dict) else loc
    partes = [
        addr.get('addressLocality'),
        addr.get('addressRegion'),
    ]
    return ", ".join([str(p).strip() for p in partes if p])


def _analizar_vacante(titulo, descripcion, calidad_extraccion='completa', descripcion_ausente=False):
    """
    Analiza la vacante separando hechos detectados (ERP y actividades manuales)
    sin descartar por salario mínimo ni por empresa previamente registrada.
    Solo descarta roles físicos operativos puros cuyo título corresponde a ROLES_FISICOS_DESCARTE.
    Si la descripción está ausente o fallida, no interpreta ausencia real de actividades manuales.
    """
    titulo_lower = (titulo or '').lower()
    if any(rol in titulo_lower for rol in ROLES_FISICOS_DESCARTE):
        return False, f"Rol físico operativo descartado ({titulo})", [], []

    if descripcion_ausente or calidad_extraccion == 'fallida' or not (descripcion or '').strip():
        return True, "Viable (descripción ausente; pendiente de diagnóstico)", [], []

    texto_completo = f"{titulo} {descripcion}".lower()
    dolores = [t for t in TERMINOS_DOLOR_MANUAL if t in texto_completo]
    erps = [e.upper() for e in ERPS_CONOCIDOS if re.search(rf'\b{re.escape(e)}\b', texto_completo)]

    return True, "Viable", list(dict.fromkeys(dolores)), list(dict.fromkeys(erps))


def _obtener_detalle_vacante(url_oferta, card_text=""):
    """
    Extrae descripción y metadatos de la oferta en Computrabajo priorizando:
    1) JSON-LD JobPosting (incluyendo @graph)
    2) HTML de descripción real (div[div-link], div.box_border, etc.)
    3) Texto de la tarjeta como último recurso
    """
    resultado = {
        'texto': '',
        'calidad_extraccion': 'fallida',
        'fuente_detalle': 'ninguna',
        'descripcion_ausente': True,
        'ubicacion_vacante': '',
        'fecha_publicacion': None,
        'funciones': [],
        'requisitos': [],
        'salario_min_mxn': None,
        'salario_max_mxn': None,
        'salario_periodicidad': 'desconocida',
        'hiring_org_name': None,
    }

    soup = None
    if url_oferta:
        if url_oferta.startswith('/'):
            url_oferta = f"https://mx.computrabajo.com{url_oferta}"
        try:
            resp = requests.get(url_oferta, headers=HEADERS_WEB, timeout=10)
            if resp.status_code == 200:
                soup = BeautifulSoup(resp.text, 'html.parser')
        except Exception:
            soup = None

    if soup is not None:
        # Prioridad 1: JSON-LD JobPosting
        jp = _extraer_json_ld_jobposting(soup)
        if jp:
            raw_desc = jp.get('description') or ''
            desc_text = BeautifulSoup(raw_desc, 'html.parser').get_text("\n", strip=True) if '<' in raw_desc else raw_desc.strip()
            resultado['ubicacion_vacante'] = _extraer_ubicacion_jobposting(jp.get('jobLocation'))
            resultado['fecha_publicacion'] = jp.get('datePosted')
            ho = jp.get('hiringOrganization')
            if isinstance(ho, dict):
                resultado['hiring_org_name'] = ho.get('name')
            s_min, s_max, per = _parsear_salario_jobposting(jp.get('baseSalary'))
            if s_min is None and desc_text:
                s_min, s_max, per = _extraer_salario_y_periodicidad(desc_text)
            resultado['salario_min_mxn'] = s_min
            resultado['salario_max_mxn'] = s_max
            resultado['salario_periodicidad'] = per
            if len(desc_text) >= 60:
                resultado['texto'] = desc_text[:4000]
                resultado['calidad_extraccion'] = 'completa'
                resultado['fuente_detalle'] = 'json_ld'
                resultado['descripcion_ausente'] = False
                resultado['funciones'], resultado['requisitos'] = _extraer_secciones_descripcion(desc_text)
                return resultado

        # Prioridad 2: HTML de descripción real (evitando banner corto "Ya aplicaste")
        html_text = ""
        for sel in ('div[div-link="offer"]', 'div[div-link]', 'div.box_border', '[data-offers-grid-detail]', '.t_word_wrap'):
            for el in soup.select(sel):
                cand = el.get_text("\n", strip=True)
                if len(cand) >= 120 and 'ya aplicaste a esta oferta' not in cand.lower()[:50]:
                    html_text = cand
                    break
            if html_text:
                break

        if html_text:
            s_min, s_max, per = _extraer_salario_y_periodicidad(html_text)
            resultado['texto'] = html_text[:4000]
            resultado['calidad_extraccion'] = 'completa'
            resultado['fuente_detalle'] = 'html_detalle'
            resultado['descripcion_ausente'] = False
            resultado['salario_min_mxn'] = resultado['salario_min_mxn'] or s_min
            resultado['salario_max_mxn'] = resultado['salario_max_mxn'] or s_max
            if resultado['salario_periodicidad'] == 'desconocida':
                resultado['salario_periodicidad'] = per
            resultado['funciones'], resultado['requisitos'] = _extraer_secciones_descripcion(html_text)
            return resultado

    # Prioridad 3: Texto de la tarjeta como último recurso
    card_clean = (card_text or '').strip()
    if card_clean:
        s_min, s_max, per = _extraer_salario_y_periodicidad(card_clean)
        resultado['texto'] = card_clean[:1500]
        resultado['calidad_extraccion'] = 'parcial'
        resultado['fuente_detalle'] = 'tarjeta'
        resultado['descripcion_ausente'] = True
        resultado['salario_min_mxn'] = resultado['salario_min_mxn'] or s_min
        resultado['salario_max_mxn'] = resultado['salario_max_mxn'] or s_max
        if resultado['salario_periodicidad'] == 'desconocida':
            resultado['salario_periodicidad'] = per
        return resultado

    return resultado


def _extraer_ubicacion_tarjeta(card):
    """Extrae la ubicación publicada desde una tarjeta del listado de Computrabajo."""
    for p in card.select('p.fs16'):
        txt = p.get_text(" ", strip=True)
        if not txt:
            continue
        # La línea de empresa suele contener <a> o span de calificación; la de ubicación tiene coma o municipio/estado
        if ',' in txt and not p.select_one('a.fc_base'):
            return txt
    spans = [s.get_text(" ", strip=True) for s in card.select('p.fs16.fc_base span') if s.get_text(strip=True)]
    return ", ".join(spans) if spans else ""


def buscar_vacantes_web(giro, ciudad, puesto_especifico=None, permitir_otra_region=False):
    """
    Busca vacantes activas de Puestos Puente en Computrabajo México usando URLs con
    segmento geográfico explícito (`/trabajo-de-{puesto}-en-{ciudad}`) y valida
    individualmente la ubicación publicada de cada vacante.
    """
    puesto_busqueda = puesto_especifico or random.choice(PUESTOS_PUENTE)
    url = _construir_url_computrabajo(puesto_busqueda, ciudad)
    print(f"\n[EMPLEOS] Buscando Puesto Puente '{puesto_busqueda}' en '{ciudad}' -> {url}")

    vacantes_viables = []
    descartes_geograficos = 0
    descartes_fisicos = 0
    try:
        response = requests.get(url, headers=HEADERS_WEB, timeout=15)
        if response.status_code != 200:
            print(f"[-] Computrabajo respondió HTTP {response.status_code}")
            return []

        soup = BeautifulSoup(response.text, 'html.parser')
        job_cards = soup.select('article.box_offer') or soup.find_all('article')

        for card in job_cards[:15]:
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

                if not company_name or len(company_name) <= 2 or company_name.lower() == job_title.lower():
                    continue

                card_text = card.get_text(" ", strip=True)
                ubicacion_tarjeta = _extraer_ubicacion_tarjeta(card)

                # Validación geográfica preliminar por tarjeta antes de consultar detalle
                if ubicacion_tarjeta:
                    geo_ok, geo_motivo = _ubicacion_compatible(ubicacion_tarjeta, ciudad, permitir_otra_region)
                    if not geo_ok:
                        descartes_geograficos += 1
                        print(f"   [DESCARTE GEO] {company_name} | {job_title} -> {geo_motivo}")
                        continue

                sal_min_card, sal_max_card, per_card = _extraer_salario_y_periodicidad(card_text)
                detalle = _obtener_detalle_vacante(href, card_text=card_text)

                ubicacion_vacante = detalle['ubicacion_vacante'] or ubicacion_tarjeta
                geo_ok_det, geo_motivo_det = _ubicacion_compatible(ubicacion_vacante, ciudad, permitir_otra_region)
                if not geo_ok_det:
                    descartes_geograficos += 1
                    print(f"   [DESCARTE GEO] {company_name} | {job_title} -> {geo_motivo_det}")
                    continue

                sal_min = detalle['salario_min_mxn'] if detalle['salario_min_mxn'] is not None else sal_min_card
                sal_max = detalle['salario_max_mxn'] if detalle['salario_max_mxn'] is not None else sal_max_card
                periodicidad = detalle['salario_periodicidad'] if detalle['salario_periodicidad'] != 'desconocida' else per_card

                viable, motivo, dolores, erps = _analizar_vacante(
                    job_title,
                    detalle['texto'],
                    calidad_extraccion=detalle['calidad_extraccion'],
                    descripcion_ausente=detalle['descripcion_ausente'],
                )
                if not viable:
                    descartes_fisicos += 1
                    print(f"   [DESCARTADA] {company_name} | {job_title} -> {motivo}")
                    continue

                tipo_empleador = _clasificar_empleador(company_name, detalle['texto'])
                url_full = f"https://mx.computrabajo.com{href}" if href and href.startswith('/') else (href or url)
                external_id = _extraer_external_id_computrabajo(url_full)

                vacantes_viables.append({
                    'empresa': company_name,
                    'puesto': job_title,
                    'puesto_puente_categoria': puesto_busqueda,
                    'ciudad': ciudad,
                    'ubicacion_vacante': ubicacion_vacante or ciudad,
                    'external_id': external_id,
                    'portal': 'computrabajo',
                    'salario_min_mxn': sal_min,
                    'salario_max_mxn': sal_max,
                    'salario_periodicidad': periodicidad,
                    'dolores': dolores,
                    'erps': erps,
                    'funciones': detalle['funciones'],
                    'requisitos': detalle['requisitos'],
                    'calidad_extraccion': detalle['calidad_extraccion'],
                    'fuente_detalle': detalle['fuente_detalle'],
                    'descripcion_ausente': detalle['descripcion_ausente'],
                    'tipo_empleador': tipo_empleador,
                    'descripcion_disponible': detalle['texto'][:4000],
                    'evidencia_textual': detalle['texto'][:1500],
                    'url_vacante': url_full,
                    'publicada_en': detalle['fecha_publicacion'],
                })
                time.sleep(0.25)
            except Exception:
                continue
    except Exception as e:
        print(f"[-] Error al consultar Computrabajo: {e}")

    print(
        f"[EMPLEOS] {len(vacantes_viables)} vacantes viables | "
        f"descartes_geograficos={descartes_geograficos} | descartes_fisicos={descartes_fisicos}"
    )
    return vacantes_viables


def _construir_resumen_hecho(emp):
    """Construye resumen estrictamente basado en hechos publicados (sin estimaciones de ahorro)."""
    partes = [f"Vacante publicada: {emp['puesto']}"]
    if emp.get('ubicacion_vacante'):
        partes.append(f"Ubicación vacante: {emp['ubicacion_vacante']}")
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
    elif emp.get('descripcion_ausente'):
        partes.append("Descripción detallada no disponible (pendiente de diagnóstico)")
    if emp.get('tipo_empleador') and emp['tipo_empleador'] != 'empleador_directo':
        partes.append(f"Anunciante: {emp['tipo_empleador'].replace('_', ' ')}")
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
    y un índice auxiliar por nombre normalizado cuando la empresa ya está verificada,
    para reutilizar contacto previo sin fusionar homónimos no verificados.
    """
    por_hash = {}
    por_nombre = {}
    try:
        conn = mysql.connector.connect(**DB_CONFIG)
        cur = conn.cursor(dictionary=True)
        cur.execute("""
            SELECT id, empresa, identidad_empresa_hash, estado_identidad, telefono_whatsapp,
                   telefono_fijo_oficina, correo_corporativo, url_origen, ubicacion_local
            FROM prospectos_master
            WHERE estado_identidad IS NULL OR estado_identidad != 'no_verificada'
        """)
        for row in cur.fetchall():
            if row.get('identidad_empresa_hash'):
                por_hash[row['identidad_empresa_hash']] = row
            nombre_norm = _normalizar_texto(row.get('empresa'))
            if nombre_norm and (row.get('url_origen') not in (None, '', 'N/A') or row.get('telefono_whatsapp') or row.get('telefono_fijo_oficina')):
                por_nombre.setdefault(nombre_norm, row)
        cur.close()
        conn.close()
    except Exception as e:
        print(f"[-] Error al consultar empresas existentes: {e}")
    return {'por_hash': por_hash, 'por_nombre': por_nombre}


def motor_empleos_y_enriquecimiento(giro, ciudad, puesto_especifico=None, permitir_otra_region=False):
    """
    Busca vacantes de Puestos Puente con precisión geográfica, extrae descripciones estructuradas,
    reutiliza BD y caché por empresa en la misma corrida (enriqueciendo cada empresa una sola vez),
    conserva todas las vacantes distintas y nunca descarta empresas sin teléfono.
    """
    empresas_contratando = buscar_vacantes_web(
        giro,
        ciudad,
        puesto_especifico=puesto_especifico,
        permitir_otra_region=permitir_otra_region,
    )
    leads_enriquecidos = []
    indice_bd = _cargar_mapa_empresas_existentes()
    if isinstance(indice_bd, dict) and 'por_hash' in indice_bd:
        empresas_por_hash = indice_bd['por_hash']
        empresas_por_nombre = indice_bd.get('por_nombre', {})
    else:
        empresas_por_hash = indice_bd or {}
        empresas_por_nombre = {}

    cache_corrida = {}

    for emp in empresas_contratando:
        nombre_empresa = emp['empresa']
        nombre_norm = _normalizar_texto(nombre_empresa)
        ubicacion_vac = emp.get('ubicacion_vacante') or ciudad
        identidad_preliminar = generar_identidad_empresa(nombre_empresa, ubicacion_vac, '')

        existente = None
        if identidad_preliminar and identidad_preliminar in empresas_por_hash:
            existente = empresas_por_hash[identidad_preliminar]
        elif nombre_norm in cache_corrida:
            existente = cache_corrida[nombre_norm]
        elif nombre_norm in empresas_por_nombre and _ubicacion_compatible(
            empresas_por_nombre[nombre_norm].get('ubicacion_local', ''), ciudad, permitir_otra_region=True
        )[0]:
            # Solo reutilizar por nombre desde BD si es empresa verificable en BD y su identidad coincide o tiene dominio conocido
            cand = empresas_por_nombre[nombre_norm]
            if cand.get('estado_identidad') == 'verificada' and _ubicacion_compatible(cand.get('ubicacion_local', ''), ciudad, permitir_otra_region=False)[0]:
                existente = cand

        telefono = None
        correo = 'N/A'
        web = 'N/A'
        domicilio_empresa = ubicacion_vac

        if existente:
            telefono = existente.get('telefono_whatsapp') or existente.get('telefono_fijo_oficina')
            correo = existente.get('correo_corporativo') or 'N/A'
            web = existente.get('url_origen') or 'N/A'
            domicilio_empresa = existente.get('ubicacion_local') or ubicacion_vac
            print(f"[ENRIQUECER] Empresa existente '{nombre_empresa}': reutilizando contacto sin re-consultar APIs.")
        else:
            gratis = enriquecer_gratis_primero(nombre_empresa, ubicacion_vac)
            telefono = gratis.get('telefono')
            correo = gratis.get('correo', 'N/A')
            web = gratis.get('web', 'N/A')

            if not telefono:
                print(f"[ENRIQUECER] Sin teléfono gratis para '{nombre_empresa}', consultando Google Places...")
                query = f"{nombre_empresa} {ciudad}"
                try:
                    results, _ = obtener_datos_places(query, max_results=1)
                    if results:
                        best_match = results[0]
                        telefono = best_match.get('formatted_phone_number') or telefono
                        web = best_match.get('website') or web
                        domicilio_empresa = best_match.get('formatted_address', domicilio_empresa)
                    time.sleep(0.35)
                except Exception as e:
                    print(f"[-] Error enriqueciendo {nombre_empresa}: {e}")

            cache_corrida[nombre_norm] = {
                'telefono_whatsapp': telefono,
                'correo_corporativo': correo,
                'url_origen': web,
                'ubicacion_local': domicilio_empresa,
            }

        dominio = (
            urlparse(web if str(web).startswith('http') else f"https://{web}").netloc.replace('www.', '')
            if web and web != 'N/A' else 'N/A'
        )
        identidad = (
            existente.get('identidad_empresa_hash')
            if existente and existente.get('identidad_empresa_hash')
            else generar_identidad_empresa(nombre_empresa, domicilio_empresa, dominio)
        )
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
            'ubicacion_local': domicilio_empresa,
            'ubicacion_vacante': ubicacion_vac,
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
                    'tipo_empleador': emp.get('tipo_empleador') or _clasificar_empleador(nombre_empresa, emp.get('descripcion_disponible', '')),
                    'calidad_extraccion': emp.get('calidad_extraccion', 'completa'),
                    'descripcion_ausente': emp.get('descripcion_ausente', False),
                    'ubicacion_vacante': ubicacion_vac,
                    'funciones_detectadas': emp.get('funciones', []),
                    'requisitos_detectados': emp.get('requisitos', []),
                },
                'estimaciones_economicas': estimaciones,
                'vacante': {
                    'external_id': emp['external_id'],
                    'portal': emp['portal'],
                    'titulo_puesto': emp['puesto'],
                    'puesto_puente_categoria': emp['puesto_puente_categoria'],
                    'ciudad': ubicacion_vac,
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
                        'ubicacion_vacante': ubicacion_vac,
                        'fecha_publicacion': emp['publicada_en'],
                        'calidad_extraccion': emp.get('calidad_extraccion', 'completa'),
                        'fuente_detalle': emp.get('fuente_detalle', 'tarjeta'),
                        'descripcion_ausente': emp.get('descripcion_ausente', False),
                        'tipo_empleador': emp.get('tipo_empleador') or _clasificar_empleador(nombre_empresa, emp.get('descripcion_disponible', '')),
                        'salario_min_mxn': emp.get('salario_min_mxn'),
                        'salario_max_mxn': emp.get('salario_max_mxn'),
                        'salario_periodicidad': emp.get('salario_periodicidad', 'desconocida'),
                        'erps_mencionados': emp.get('erps', []),
                        'actividades_manuales_detectadas': emp.get('dolores', []),
                        'funciones_detectadas': emp.get('funciones', []),
                        'requisitos_detectados': emp.get('requisitos', []),
                    },
                },
            },
        })
        print(f"[ENRIQUECER] [+] Señal lista: {nombre_empresa} | Puesto: {emp['puesto']} | Calidad: {emp.get('calidad_extraccion', 'completa')} | Tel: {telefono or 'Sin teléfono'}")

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
