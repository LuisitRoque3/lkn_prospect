import os
import json
import datetime
import hashlib
import time
import random
import requests
import re
import mysql.connector
from mysql.connector import Error
from urllib.parse import urlparse
from bs4 import BeautifulSoup
from config import (
    DB_CONFIG, GOOGLE_PLACES_API_KEY, CIUDADES, GIROS,
    MAX_GOOGLE_PLACES_CALLS_DIA, PUESTOS_PUENTE, ROLES_FISICOS_DESCARTE
)

try:
    import fcntl
except ImportError:
    fcntl = None

PATRONES_NOMBRE_PUESTO = (
    'coordinador', 'auxiliar', 'analista', 'ejecutivo', 'asesor',
    'asistente', 'administrativo', 'gerente', 'jefe de ', 'supervisor',
    'encargado de ', 'operador de ', 'vendedor', 'controlador de ',
)

def _normalizar_texto_identidad(valor):
    if not valor or str(valor).strip().upper() == 'N/A':
        return ''
    texto = str(valor).lower().strip()
    texto = re.sub(r'[^a-z0-9áéíóúüñ]+', ' ', texto)
    return re.sub(r'\s+', ' ', texto).strip()

def es_nombre_puesto_no_verificado(empresa):
    """
    Detecta nombres que corresponden a un puesto de trabajo (no a una razón social)
    para marcarlos como identidad no verificada y evitar falsas colisiones.
    """
    emp_norm = _normalizar_texto_identidad(empresa)
    if not emp_norm:
        return True
    puestos_conocidos = {_normalizar_texto_identidad(p) for p in PUESTOS_PUENTE + ROLES_FISICOS_DESCARTE}
    if emp_norm in puestos_conocidos:
        return True
    # Si inicia con un título de cargo o rol físico y no contiene sufijos societarios
    if any(suf in emp_norm for suf in (' s a ', ' sa de cv', ' s de rl', ' sc ', ' grupo ', ' transportes ', ' industrial ')):
        return False
    roles_norm = [_normalizar_texto_identidad(r) for r in ROLES_FISICOS_DESCARTE]
    return any(emp_norm.startswith(pref) for pref in PATRONES_NOMBRE_PUESTO) or any(
        emp_norm == r or emp_norm.startswith(r + ' ') for r in roles_norm if r
    )

def generar_identidad_empresa(empresa, ubicacion='', dominio=''):
    """
    Genera un hash SHA-256 determinista para identificar empresas incluso sin
    teléfono o ante cambio de teléfono:
    - Retorna None si el nombre corresponde a un puesto de trabajo (identidad no verificada).
    - Incluye dominio normalizado si existe; si también hay ubicación distinta o no hay dominio,
      combina nombre + dominio + ubicación normalizada según corresponda.
    """
    if es_nombre_puesto_no_verificado(empresa):
        return None

    emp_norm = _normalizar_texto_identidad(empresa)
    dom_norm = ''
    if dominio and str(dominio).strip().upper() != 'N/A':
        dom_str = str(dominio).strip().lower()
        parsed = urlparse(dom_str if dom_str.startswith('http') else f'https://{dom_str}')
        dom_norm = (parsed.netloc or dom_str).replace('www.', '').strip('/')
    loc_norm = _normalizar_texto_identidad(ubicacion)

    if dom_norm:
        clave = f"{emp_norm}|{dom_norm}"
    else:
        clave = f"{emp_norm}|{loc_norm}"
    return hashlib.sha256(clave.encode('utf-8')).hexdigest()

def generar_hash_vacante(portal, external_id=None, url_original=None, titulo_puesto='', ciudad=''):
    """
    Genera un hash determinista para deduplicar vacantes y señales de forma idempotente
    bajo ejecuciones repetidas o concurrentes.
    """
    portal_norm = (portal or 'computrabajo').lower().strip()
    if external_id and str(external_id).strip():
        base = f"{portal_norm}|ext|{str(external_id).strip().upper()}"
    elif url_original and str(url_original).strip():
        parsed = urlparse(str(url_original).strip())
        base = f"{portal_norm}|url|{parsed.netloc.lower()}{parsed.path.rstrip('/').lower()}"
    else:
        base = f"{portal_norm}|txt|{_normalizar_texto_identidad(titulo_puesto)}|{_normalizar_texto_identidad(ciudad)}"
    return hashlib.sha256(base.encode('utf-8')).hexdigest()

def generar_hash_evidencia(fuente, categoria_dato, url_origen, evidencia_textual):
    """Hash del contenido de evidencia para append-only sin duplicar capturas idénticas."""
    clave = f"{(fuente or '').lower().strip()}|{(categoria_dato or 'hecho_publicado').lower().strip()}|{(url_origen or '').strip()}|{(evidencia_textual or '').strip()}"
    return hashlib.sha256(clave.encode('utf-8')).hexdigest()

def persistir_senal_y_evidencia(cursor, prospecto_id, lead):
    """
    Persiste de forma idempotente la señal comercial, vacante estructurada y
    evidencia append-only en las tablas de Fase 1.
    Nunca sobrescribe evidencias históricas previas ni marca expirada una vacante
    solo por no aparecer en una búsqueda posterior.
    """
    senal_data = lead.get('senal_estructurada')
    if not senal_data:
        return

    vac = senal_data.get('vacante') or {}
    ev = senal_data.get('evidencia') or {}

    hash_dedup = generar_hash_vacante(
        vac.get('portal', 'computrabajo'),
        vac.get('external_id'),
        vac.get('url_original'),
        vac.get('titulo_puesto') or senal_data.get('titulo', ''),
        vac.get('ciudad') or lead.get('ubicacion_local', '')
    )

    # 1. UPSERT idempotente de senales_comerciales
    cursor.execute("""
        INSERT INTO senales_comerciales
            (prospecto_id, tipo, titulo, resumen_hecho, inferencias_extractor, estimaciones_economicas,
             hash_dedup, vigencia_estado, detectada_en, ultima_confirmacion_en, created_at, updated_at)
        VALUES (%s, %s, %s, %s, %s, %s, %s, 'activa', NOW(), NOW(), NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            resumen_hecho = COALESCE(VALUES(resumen_hecho), resumen_hecho),
            inferencias_extractor = COALESCE(VALUES(inferencias_extractor), inferencias_extractor),
            estimaciones_economicas = COALESCE(VALUES(estimaciones_economicas), estimaciones_economicas),
            vigencia_estado = 'activa',
            ultima_confirmacion_en = NOW(),
            updated_at = NOW()
    """, (
        prospecto_id,
        senal_data.get('tipo', 'vacante_puesto_puente'),
        (senal_data.get('titulo') or 'Señal comercial')[:255],
        senal_data.get('resumen_hecho'),
        json.dumps(senal_data.get('inferencias_extractor'), ensure_ascii=False) if senal_data.get('inferencias_extractor') is not None else None,
        json.dumps(senal_data.get('estimaciones_economicas'), ensure_ascii=False) if senal_data.get('estimaciones_economicas') is not None else None,
        hash_dedup,
    ))

    cursor.execute(
        "SELECT id FROM senales_comerciales WHERE prospecto_id = %s AND hash_dedup = %s LIMIT 1",
        (prospecto_id, hash_dedup)
    )
    row_senal = cursor.fetchone()
    if not row_senal:
        return
    senal_id = row_senal[0]

    # 2. UPSERT idempotente de vacantes (si trae datos de vacante)
    vacante_id = None
    if vac:
        portal = vac.get('portal', 'computrabajo')
        cursor.execute("""
            INSERT INTO vacantes
                (senal_id, prospecto_id, external_id, portal, titulo_puesto, puesto_puente_categoria,
                 ciudad, url_original, descripcion_disponible, publicada_en, primera_deteccion_en,
                 ultima_confirmacion_en, salario_min_mxn, salario_max_mxn, salario_periodicidad,
                 erps_mencionados, actividades_manuales_detectadas, vigencia_estado, hash_dedup,
                 created_at, updated_at)
            VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, NOW(), NOW(), %s, %s, %s, %s, %s, 'activa', %s, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                external_id = COALESCE(VALUES(external_id), external_id),
                url_original = COALESCE(VALUES(url_original), url_original),
                descripcion_disponible = COALESCE(VALUES(descripcion_disponible), descripcion_disponible),
                salario_min_mxn = COALESCE(VALUES(salario_min_mxn), salario_min_mxn),
                salario_max_mxn = COALESCE(VALUES(salario_max_mxn), salario_max_mxn),
                salario_periodicidad = IF(VALUES(salario_periodicidad) != 'desconocida', VALUES(salario_periodicidad), salario_periodicidad),
                erps_mencionados = COALESCE(VALUES(erps_mencionados), erps_mencionados),
                actividades_manuales_detectadas = COALESCE(VALUES(actividades_manuales_detectadas), actividades_manuales_detectadas),
                vigencia_estado = 'activa',
                ultima_confirmacion_en = NOW(),
                updated_at = NOW()
        """, (
            senal_id,
            prospecto_id,
            vac.get('external_id'),
            portal,
            (vac.get('titulo_puesto') or 'Vacante')[:255],
            vac.get('puesto_puente_categoria'),
            vac.get('ciudad'),
            vac.get('url_original'),
            vac.get('descripcion_disponible'),
            vac.get('publicada_en'),
            vac.get('salario_min_mxn'),
            vac.get('salario_max_mxn'),
            vac.get('salario_periodicidad', 'desconocida'),
            json.dumps(vac.get('erps_mencionados') or [], ensure_ascii=False),
            json.dumps(vac.get('actividades_manuales_detectadas') or [], ensure_ascii=False),
            hash_dedup,
        ))

        cursor.execute(
            "SELECT id FROM vacantes WHERE prospecto_id = %s AND portal = %s AND hash_dedup = %s LIMIT 1",
            (prospecto_id, portal, hash_dedup)
        )
        row_vac = cursor.fetchone()
        if row_vac:
            vacante_id = row_vac[0]

    # 3. INSERT append-only de evidencias_fuente (preserva historial si cambia el texto/evidencia)
    if ev:
        hash_ev = generar_hash_evidencia(
            ev.get('fuente', 'computrabajo'),
            ev.get('categoria_dato', 'hecho_publicado'),
            ev.get('url_origen'),
            ev.get('evidencia_textual')
        )
        cursor.execute("""
            INSERT IGNORE INTO evidencias_fuente
                (prospecto_id, senal_id, vacante_id, fuente, categoria_dato, url_origen,
                 evidencia_textual, payload_resumen, hash_contenido, capturada_en, created_at, updated_at)
            VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, NOW(), NOW(), NOW())
        """, (
            prospecto_id,
            senal_id,
            vacante_id,
            ev.get('fuente', 'computrabajo'),
            ev.get('categoria_dato', 'hecho_publicado'),
            ev.get('url_origen'),
            ev.get('evidencia_textual'),
            json.dumps(ev.get('payload_resumen'), ensure_ascii=False) if ev.get('payload_resumen') is not None else None,
            hash_ev,
        ))

def _ruta_cuota_places():
    base_dir = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    storage_dir = os.path.join(base_dir, 'storage', 'app')
    os.makedirs(storage_dir, exist_ok=True)
    return os.path.join(storage_dir, 'google_places_quota.json')

def _ruta_commercial_reset_lock():
    base_dir = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    return os.path.join(base_dir, 'storage', 'app', 'commercial_reset.lock')

def _ruta_motor_writer_lock():
    base_dir = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    storage_dir = os.path.join(base_dir, 'storage', 'app')
    os.makedirs(storage_dir, exist_ok=True)
    return os.path.join(storage_dir, 'motor_writer.lock')

def _hay_reinicio_comercial_activo():
    return os.path.exists(_ruta_commercial_reset_lock())

def _verificar_y_consumir_cuota_places():
    """
    Controla el tope diario duro de llamadas a Google Places API con bloqueo
    exclusivo para concurrencia y política fail-closed ante errores de E/S o
    corrupción del contador.
    """
    hoy = datetime.date.today().isoformat()
    ruta = _ruta_cuota_places()
    lock_ruta = f"{ruta}.lock"

    try:
        with open(lock_ruta, 'a+', encoding='utf-8') as lock_file:
            if fcntl is not None:
                fcntl.flock(lock_file.fileno(), fcntl.LOCK_EX)
            try:
                data = {"fecha": hoy, "llamadas": 0}
                if os.path.exists(ruta):
                    with open(ruta, 'r', encoding='utf-8') as f:
                        loaded = json.load(f)
                    if not isinstance(loaded, dict) or not isinstance(loaded.get("llamadas", 0), int):
                        print(f"[CUOTA GOOGLE] Contador corrupto en {ruta}. Bloqueando llamada (fail-closed).")
                        return False
                    if loaded.get("fecha") == hoy:
                        data = loaded

                if data["llamadas"] >= MAX_GOOGLE_PLACES_CALLS_DIA:
                    print(f"[CUOTA GOOGLE] Tope diario alcanzado ({data['llamadas']}/{MAX_GOOGLE_PLACES_CALLS_DIA}). Se omite llamada de pago.")
                    return False

                data["llamadas"] += 1
                tmp_ruta = f"{ruta}.tmp.{os.getpid()}"
                with open(tmp_ruta, 'w', encoding='utf-8') as f:
                    json.dump(data, f)
                    f.flush()
                    os.fsync(f.fileno())
                os.replace(tmp_ruta, ruta)

                print(f"[CUOTA GOOGLE] Llamada {data['llamadas']}/{MAX_GOOGLE_PLACES_CALLS_DIA} del día.")
                return True
            finally:
                if fcntl is not None:
                    fcntl.flock(lock_file.fileno(), fcntl.LOCK_UN)
    except Exception as e:
        print(f"[CUOTA GOOGLE] Error al leer/actualizar cuota ({e}). Se bloquea llamada de pago (fail-closed).")
        return False

def obtener_datos_places(query, max_results=20, page_token=None):
    """
    Realiza una búsqueda de lugares en Google Places utilizando únicamente la Nueva API,
    respetando el tope diario de llamadas.
    Retorna (resultados_formateados, next_page_token)
    """
    if not _verificar_y_consumir_cuota_places():
        return [], None

    url_new = "https://places.googleapis.com/v1/places:searchText"
    headers_new = {
        "Content-Type": "application/json",
        "X-Goog-Api-Key": GOOGLE_PLACES_API_KEY,
        "X-Goog-FieldMask": "places.id,places.displayName,places.formattedAddress,places.nationalPhoneNumber,places.websiteUri,nextPageToken"
    }
    body_new = {
        "textQuery": query,
        "languageCode": "es-MX",
        "maxResultCount": max_results
    }
    if page_token:
        body_new["pageToken"] = page_token

    try:
        response = requests.post(url_new, json=body_new, headers=headers_new, timeout=15)
        if response.status_code == 200:
            res_json = response.json()
            places = res_json.get('places', [])
            next_token = res_json.get('nextPageToken')
            
            resultados = []
            for p in places:
                resultados.append({
                    'place_id': p.get('id', ''),
                    'name': p.get('displayName', {}).get('text', ''),
                    'formatted_address': p.get('formattedAddress', ''),
                    'formatted_phone_number': p.get('nationalPhoneNumber', ''),
                    'website': p.get('websiteUri', '')
                })
            return resultados, next_token
        else:
            print(f"[-] Error en API Nueva Google Places: {response.status_code} - {response.text}")
    except Exception as e:
        print(f"[-] Excepción de red en API Nueva Google Places: {e}")
        
    return [], None

# ==========================================
# MOTOR DE BÚSQUEDA NACIONAL (Google Maps)
# ==========================================
def motor_google_places(giro, ubicacion):
    """Busca negocios locales en Google Maps optimizando el uso de la API y leyendo hasta 3 páginas de resultados"""
    query = f"empresas de {giro} en {ubicacion}"
    print(f"\n[GOOGLE MAPS] Buscando: '{query}'...")
    
    empresas_google = []
    pagetoken = None
    paginas_leidas = 0
    max_paginas = 3
    
    try:
        while paginas_leidas < max_paginas:
            if pagetoken:
                # Esperar 2 segundos para que el token de Google se active
                time.sleep(2)
                print(f"[GOOGLE MAPS] Solicitando página {paginas_leidas + 1}...")
            
            results, pagetoken = obtener_datos_places(query, page_token=pagetoken)
            if not results:
                break
                
            # Procesar los resultados de la página actual
            for r in results:
                nombre = r.get('name')
                telefono = r.get('formatted_phone_number')
                web = r.get('website')
                direccion = r.get('formatted_address', ubicacion)
                
                # SI PASÓ POR GOOGLE, LO GUARDAMOS SÍ O SÍ para no desperdiciar el costo de la API
                dominio = urlparse(web).netloc.replace('www.', '') if web else 'N/A'
                
                empresas_google.append({
                    'empresa': nombre,
                    'giro_negocio': giro,
                    'director_nombre': 'Dueño / Encargado',
                    'correo_corporativo': 'N/A',
                    'telefono_whatsapp': telefono,
                    'tamano_estimado': 'Google Maps',
                    'ubicacion_local': direccion,
                    'url_origen': dominio,
                    'fuente_descubrimiento': 'maps',
                    'vacantes_activas': 0,
                    'puestos_buscados': 'N/A',
                    'tamano_empresa': 'N/A',
                    'origen_detalles': 'Google Maps Search'
                })
            
            paginas_leidas += 1
            if not pagetoken:
                break
                
    except Exception as e:
        print(f"[-] Error en Motor Google Places: {e}")
        
    print(f"[GOOGLE MAPS] Encontró {len(empresas_google)} empresas con número telefónico en total ({paginas_leidas} páginas).")
    return empresas_google

def _tokens_empresa_significativos(nombre):
    """Extrae tokens significativos de una razón social removiendo sufijos legales comunes."""
    import unicodedata
    norm = unicodedata.normalize("NFKD", str(nombre or "")).encode("ascii", "ignore").decode("ascii").lower()
    norm = re.sub(r"[^a-z0-9\s]", " ", norm)
    stopwords = {"sa", "cv", "de", "s", "rl", "sapi", "sc", "ac", "del", "la", "el", "los", "las", "y", "en", "mx", "mexico"}
    return [t for t in norm.split() if len(t) > 1 and t not in stopwords]


def _coincidencia_empresa_mexicopymes(nombre_buscado, texto_candidato):
    """Valida que el enlace o título del perfil en MexicoPymes corresponda realmente a la empresa consultada."""
    tokens_buscados = _tokens_empresa_significativos(nombre_buscado)
    tokens_cand = set(_tokens_empresa_significativos(texto_candidato))
    if not tokens_buscados or not tokens_cand:
        return False
    coincidencias = sum(1 for t in tokens_buscados if t in tokens_cand)
    ratio = coincidencias / len(tokens_buscados)
    return coincidencias >= 1 and ratio >= 0.7


def enriquecer_con_mexicopymes(nombre, ubicacion):
    """
    Busca una empresa en mexicopymes.com y obtiene teléfono, email y sitio web adicionales
    validando estrictamente que el perfil encontrado corresponda a la empresa consultada.
    """
    headers = {
        "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36"
    }
    
    # 1. Buscar en el buscador
    search_url = f"https://www.mexicopymes.com/buscar/?q={requests.utils.quote(nombre)}"
    try:
        res = requests.get(search_url, headers=headers, timeout=10)
        if res.status_code != 200:
            return {}
            
        soup = BeautifulSoup(res.text, 'html.parser')
        
        # Buscar un enlace '/info/' cuyo texto o slug coincida realmente con la empresa buscada
        profile_url = None
        for link in soup.find_all('a', href=True):
            href = link['href']
            if "/info/" not in href:
                continue
            link_text = link.get_text(" ", strip=True)
            slug_text = href.split("/info/")[-1].replace("-", " ")
            if _coincidencia_empresa_mexicopymes(nombre, f"{link_text} {slug_text}"):
                profile_url = href
                break
                
        if not profile_url:
            return {}
            
        # Asegurar URL absoluta
        if not profile_url.startswith("http"):
            profile_url = "https://mexicopymes.com" + profile_url if profile_url.startswith("/") else "https://mexicopymes.com/" + profile_url
            
        # Extraer el n_id del final de la URL del perfil
        n_id = profile_url.split("-")[-1]
        if not n_id or len(n_id) < 5:
            return {}
            
        # 2. Consultar la página del perfil y confirmar identidad del registro antes del AJAX
        res_profile = requests.get(profile_url, headers=headers, timeout=10)
        web = "N/A"
        if res_profile.status_code == 200:
            soup_profile = BeautifulSoup(res_profile.text, 'html.parser')
            h1 = soup_profile.find('h1')
            titulo_perfil = h1.get_text(" ", strip=True) if h1 else ""
            if titulo_perfil and not _coincidencia_empresa_mexicopymes(nombre, titulo_perfil):
                return {}
            for link in soup_profile.find_all('a', href=True):
                href = link['href']
                if "http" in href and "mexicopymes.com" not in href and "google.com" not in href and "waze.com" not in href and "facebook.com" not in href and "instagram.com" not in href and "linkedin.com" not in href:
                    web = href
                    break
                    
        # 3. Consultar endpoints AJAX para obtener datos reales
        ajax_headers = {
            "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36",
            "X-Requested-With": "XMLHttpRequest",
            "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8",
            "Accept": "application/json",
            "Referer": profile_url
        }
        
        telefono = "N/A"
        correo = "N/A"
        
        # AJAX Teléfono
        try:
            res_tel = requests.post("https://mexicopymes.com/ajax/mostrar_numero.php", data={"n_id": n_id, "n_type": "P1"}, headers=ajax_headers, timeout=8)
            if res_tel.status_code == 200:
                tel_json = res_tel.json()
                if tel_json.get("ok") and tel_json.get("value"):
                    raw_tel = tel_json.get("value")
                    telefono = "".join(filter(str.isdigit, raw_tel))
                    if not telefono.startswith("52") and len(telefono) == 10:
                        telefono = "52" + telefono
        except Exception as e:
            pass
            
        # AJAX Correo
        try:
            res_cor = requests.post("https://mexicopymes.com/ajax/mostrar_email.php", data={"n_id": n_id, "n_type": "E"}, headers=ajax_headers, timeout=8)
            if res_cor.status_code == 200:
                cor_json = res_cor.json()
                if cor_json.get("ok") and cor_json.get("value"):
                    correo = cor_json.get("value").strip()
        except Exception as e:
            pass
            
        return {
            "telefono": telefono if telefono != "N/A" else None,
            "correo": correo if correo != "N/A" else None,
            "web": web if web != "N/A" else None
        }
        
    except Exception as e:
        print(f"[-] Error al enriquecer con MexicoPymes para '{nombre}': {e}")
        
    return {}

def escanear_sitio_web_oficial(url):
    """
    Rastrea el sitio web oficial del negocio para extraer WhatsApp, correos y redes sociales.
    """
    if not url or url == 'N/A':
        return {}
        
    if not url.startswith("http"):
        url = "https://" + url
        
    headers = {
        "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36"
    }
    
    try:
        response = requests.get(url, headers=headers, timeout=8)
        if response.status_code != 200:
            return {}
            
        soup = BeautifulSoup(response.text, 'html.parser')
        html_content = response.text
        
        # 1. Buscar enlaces de WhatsApp (wa.me, api.whatsapp.com, etc.)
        whatsapp_tel = None
        for link in soup.find_all('a', href=True):
            href = link['href']
            if 'wa.me' in href or 'api.whatsapp.com/send' in href or 'whatsapp.com/send' in href:
                # Evitar basura de parámetros de consulta (ej: %20 -> 20) limpiando el query string
                base_url = href.split('?')[0]
                
                # Si contiene parámetro explícito de teléfono
                if 'phone=' in href:
                    from urllib.parse import urlparse, parse_qs
                    try:
                        query_params = parse_qs(urlparse(href).query)
                        phone_val = query_params.get('phone')
                        if phone_val:
                            base_url = phone_val[0]
                    except Exception:
                        pass
                
                phone_digits = "".join(filter(str.isdigit, base_url))
                if len(phone_digits) >= 10:
                    if len(phone_digits) == 10:
                        whatsapp_tel = "52" + phone_digits
                    else:
                        whatsapp_tel = phone_digits
                    break
                    
        # 2. Buscar correos electrónicos en el texto
        email_pattern = r'[a-zA-Z0-9.-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}'
        emails = re.findall(email_pattern, html_content)
        valid_emails = [e for e in emails if not any(x in e.lower() for x in ['.png', '.jpg', '.jpeg', '.gif', 'bootstrap', 'jquery', 'wix', 'wordpress'])]
        correo = valid_emails[0] if valid_emails else None
        
        return {
            "whatsapp": whatsapp_tel,
            "correo": correo
        }
        
    except Exception:
        pass
        
    return {}

def enriquecer_gratis_primero(nombre_empresa, ubicacion, telefono_actual=None, correo_actual=None, web_actual=None):
    """
    Intenta obtener teléfono, correo y web usando únicamente fuentes gratuitas
    (MexicoPymes y scraping del sitio web oficial) antes de recurrir a Google Places.
    """
    tel = telefono_actual
    correo = correo_actual if correo_actual and correo_actual != 'N/A' else None
    web = web_actual if web_actual and web_actual != 'N/A' else None

    if not tel or not web or not correo:
        extra = enriquecer_con_mexicopymes(nombre_empresa, ubicacion)
        if extra:
            if not tel and extra.get('telefono'):
                tel = extra['telefono']
            if not correo and extra.get('correo'):
                correo = extra['correo']
            if not web and extra.get('web'):
                web = extra['web']

    if web and (not tel or not correo):
        site_info = escanear_sitio_web_oficial(web)
        if site_info:
            if site_info.get('whatsapp'):
                tel = site_info['whatsapp']
            if not correo and site_info.get('correo'):
                correo = site_info['correo']

    return {
        "telefono": tel,
        "correo": correo or 'N/A',
        "web": web or 'N/A'
    }

# ==========================================
# BASE DE DATOS
# ==========================================
def _persistir_leads_impl(leads):
    if not leads:
        return 0, 0, []
    
    # Normalizar teléfonos de inmediato y enrutar tipo 800 a fijo
    for l in leads:
        l['telefono_fijo_oficina'] = None
        tel = l.get('telefono_whatsapp')
        if tel:
            digits = "".join(filter(str.isdigit, tel))
            if digits.startswith('01800') and len(digits) >= 12:
                digits = digits[2:]
            
            if digits.startswith('800') or digits.startswith('1800'):
                l['telefono_fijo_oficina'] = digits
                l['telefono_whatsapp'] = None
            else:
                if digits.startswith('521'):
                    l['telefono_whatsapp'] = digits[:13]
                elif digits.startswith('52'):
                    l['telefono_whatsapp'] = digits[:12]
                else:
                    l['telefono_whatsapp'] = digits[:10]

    # Detectar teléfonos compartidos entre empresas distintas en la misma corrida:
    # si un teléfono aparece en >1 razón social distinta, marcarlo como no verificado,
    # no fusionar por él ni habilitarlo como contacto comercial confirmado.
    tel_a_empresas = {}
    for l in leads:
        tel_norm = l.get('telefono_whatsapp') or l.get('telefono_fijo_oficina')
        if not tel_norm:
            continue
        tokens = tuple(sorted(set(_tokens_empresa_significativos(l.get('empresa', '')))))
        if tokens:
            tel_a_empresas.setdefault(tel_norm, set()).add(tokens)

    telefonos_compartidos = {t for t, emps in tel_a_empresas.items() if len(emps) > 1}
    if telefonos_compartidos:
        for l in leads:
            tel_norm = l.get('telefono_whatsapp') or l.get('telefono_fijo_oficina')
            if tel_norm in telefonos_compartidos:
                l['telefono_no_verificado'] = tel_norm
                l['contacto_verificado'] = False
                l['telefono_whatsapp'] = None
                l['telefono_fijo_oficina'] = None
                if l.get('url_origen') in (None, '', 'N/A'):
                    l['estado_identidad'] = 'parcial'
                sen_est = l.get('senal_estructurada') or {}
                if isinstance(sen_est.get('inferencias_extractor'), dict):
                    sen_est['inferencias_extractor']['contacto_no_verificado_motivo'] = 'telefono_compartido_entre_empresas'

    # Deduplicar en memoria tras la normalización diferenciando empresa vs. vacante/señal
    leads_dict = {}
    for idx, l in enumerate(leads):
        if not l.get('identidad_empresa_hash'):
            l['identidad_empresa_hash'] = generar_identidad_empresa(
                l.get('empresa', ''),
                l.get('ubicacion_local', ''),
                l.get('url_origen', '')
            )
        tel = l.get('telefono_whatsapp') or l.get('telefono_fijo_oficina')
        if tel:
            company_key = tel
        elif l['identidad_empresa_hash']:
            company_key = f"id_{l['identidad_empresa_hash']}"
        else:
            company_key = f"unverified_{idx}"

        sen_est = l.get('senal_estructurada') or {}
        vac = sen_est.get('vacante') or {}
        vac_disc = vac.get('hash_dedup') or vac.get('external_id') or vac.get('url_original') or vac.get('titulo_puesto')
        sen_disc = sen_est.get('hash_dedup') or sen_est.get('titulo')
        if vac_disc:
            key = f"{company_key}::vac::{vac_disc}"
        elif sen_disc:
            key = f"{company_key}::sen::{sen_disc}"
        else:
            key = company_key

        if key in leads_dict:
            if (l.get('correo_corporativo') and l['correo_corporativo'] != 'N/A') and (not leads_dict[key].get('correo_corporativo') or leads_dict[key]['correo_corporativo'] == 'N/A'):
                leads_dict[key] = l
        else:
            leads_dict[key] = l
    leads = list(leads_dict.values())
    
    # --- FILTRADO TEMPRANO PARA EVITAR ENRIQUECIMIENTO REDUNDANTE ---
    print(f"\n[*] Identificando leads existentes en base de datos...")
    existentes = set()
    
    telefonos_busqueda = [l['telefono_whatsapp'] for l in leads if l.get('telefono_whatsapp')]
    fijos_busqueda = [l['telefono_fijo_oficina'] for l in leads if l.get('telefono_fijo_oficina')]
    todos_telefonos = telefonos_busqueda + fijos_busqueda
    empresas_sin_tel = [l['empresa'] for l in leads if not l.get('telefono_whatsapp') and not l.get('telefono_fijo_oficina')]
    org_id = leads[0].get('organizacion_id') if leads else None
    
    # Verificar por teléfono
    if todos_telefonos:
        try:
            temp_conn = mysql.connector.connect(**DB_CONFIG)
            temp_cur = temp_conn.cursor()
            format_strings = ','.join(['%s'] * len(todos_telefonos))
            if org_id:
                query_check = f"""SELECT telefono_whatsapp, telefono_fijo_oficina 
                               FROM prospectos_scrapping 
                               WHERE (telefono_whatsapp IN ({format_strings}) OR telefono_fijo_oficina IN ({format_strings})) AND organizacion_id = %s"""
                params = tuple(todos_telefonos) + tuple(todos_telefonos) + (org_id,)
            else:
                query_check = f"""SELECT telefono_whatsapp, telefono_fijo_oficina 
                               FROM prospectos_scrapping 
                               WHERE (telefono_whatsapp IN ({format_strings}) OR telefono_fijo_oficina IN ({format_strings})) AND organizacion_id IS NULL"""
                params = tuple(todos_telefonos) + tuple(todos_telefonos)
            
            temp_cur.execute(query_check, params)
            for row in temp_cur.fetchall():
                if row[0]: existentes.add(row[0])
                if row[1]: existentes.add(row[1])
            temp_cur.close()
            temp_conn.close()
        except Exception as e:
            print(f"[-] Error al pre-calcular existentes por teléfono: {e}")

    # Verificar por identidad_empresa_hash verificable para leads sin teléfono (nunca por nombre solo)
    hashes_sin_tel_pre = [
        l['identidad_empresa_hash'] for l in leads
        if not l.get('telefono_whatsapp') and not l.get('telefono_fijo_oficina') and l.get('identidad_empresa_hash')
    ]
    if hashes_sin_tel_pre:
        try:
            temp_conn = mysql.connector.connect(**DB_CONFIG)
            temp_cur = temp_conn.cursor()
            format_strings = ','.join(['%s'] * len(hashes_sin_tel_pre))
            if org_id:
                query_check = f"""SELECT identidad_empresa_hash FROM prospectos_scrapping
                               WHERE identidad_empresa_hash IN ({format_strings}) AND organizacion_id = %s"""
                params = tuple(hashes_sin_tel_pre) + (org_id,)
            else:
                query_check = f"""SELECT identidad_empresa_hash FROM prospectos_scrapping
                               WHERE identidad_empresa_hash IN ({format_strings}) AND organizacion_id IS NULL"""
                params = tuple(hashes_sin_tel_pre)

            temp_cur.execute(query_check, params)
            for r in temp_cur.fetchall():
                if r[0]:
                    existentes.add(f"id_{r[0]}")
            temp_cur.close()
            temp_conn.close()
        except Exception as e:
            print(f"[-] Error al pre-calcular existentes por identidad verificable: {e}")

    # --- ENRIQUECIMIENTO (SOLO PARA LEADS NUEVOS) ---
    leads_a_enriquecer = [
        l for l in leads
        if (l.get('telefono_whatsapp') not in existentes) and
           (l.get('telefono_fijo_oficina') not in existentes) and
           (not l.get('identidad_empresa_hash') or f"id_{l['identidad_empresa_hash']}" not in existentes)
    ]
    print(f"\n[*] Nutriendo {len(leads_a_enriquecer)} leads nuevos (omitiendo {len(leads) - len(leads_a_enriquecer)} ya existentes)...")
    
    for idx, l in enumerate(leads_a_enriquecer):
        if not l.get('correo_corporativo') or l.get('correo_corporativo') == 'N/A' or not l.get('url_origen') or l.get('url_origen') == 'N/A':
            print(f" - [{idx+1}/{len(leads_a_enriquecer)}] Buscando en MexicoPymes para '{l['empresa']}'...")
            extra_info = enriquecer_con_mexicopymes(l['empresa'], l['ubicacion_local'])
            if extra_info:
                if extra_info.get('correo') and (not l.get('correo_corporativo') or l.get('correo_corporativo') == 'N/A'):
                    l['correo_corporativo'] = extra_info['correo']
                    print(f"   [+] Correo corporativo encontrado (MexicoPymes): {extra_info['correo']}")
                if extra_info.get('web') and (not l.get('url_origen') or l.get('url_origen') == 'N/A'):
                    l['url_origen'] = urlparse(extra_info['web']).netloc.replace('www.', '') if extra_info['web'] else 'N/A'
                    print(f"   [+] Sitio web oficial encontrado (MexicoPymes): {extra_info['web']}")
            time.sleep(0.4)
            
        web_url = l.get('url_origen')
        if web_url and web_url != 'N/A':
            print(f"   [*] Escaneando sitio web oficial: {web_url}...")
            site_info = escanear_sitio_web_oficial(web_url)
            if site_info:
                # Si escanea un celular, lo prioriza en WhatsApp
                if site_info.get('whatsapp'):
                    l['telefono_whatsapp'] = site_info['whatsapp']
                    print(f"   [+] WhatsApp directo detectado en su web: {site_info['whatsapp']}")
                if site_info.get('correo') and (not l.get('correo_corporativo') or l.get('correo_corporativo') == 'N/A'):
                    l['correo_corporativo'] = site_info['correo']
                    print(f"   [+] Correo corporativo detectado en su web: {site_info['correo']}")
            
    # Calcular conteo base
    total_encontrados = len(leads)
    nuevos_count = len(leads_a_enriquecer)
    errores_estructurados = []

    if not leads:
        return total_encontrados, nuevos_count, errores_estructurados

    # Verificación de bloqueo por reinicio comercial dentro de persistir_leads()
    if _hay_reinicio_comercial_activo():
        err = {"empresa": None, "fase": "lock", "error": "commercial_reset.lock activo: escritura abortada."}
        print(f"[BD] [-] {err['error']}")
        return total_encontrados, 0, [err]

    writer_lock_file = None
    try:
        writer_lock_file = open(_ruta_motor_writer_lock(), 'a+', encoding='utf-8')
        if fcntl is not None:
            fcntl.flock(writer_lock_file.fileno(), fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError as e_lock:
        if writer_lock_file:
            writer_lock_file.close()
        err = {"empresa": None, "fase": "writer_lock", "error": f"No se pudo adquirir motor_writer.lock exclusivo: {e_lock}"}
        print(f"[BD] [-] {err['error']}")
        return total_encontrados, 0, [err]

    procesados_ok = 0
    try:
        conexion = mysql.connector.connect(**DB_CONFIG)
        conexion.autocommit = False
        cursor = conexion.cursor()

        query_master_upsert = """INSERT INTO prospectos_master
                   (empresa, identidad_empresa_hash, estado_identidad, giro_negocio, director_nombre, correo_corporativo, telefono_whatsapp, telefono_fijo_oficina,
                    tamano_estimado, ubicacion_local, url_origen, fuente_descubrimiento,
                    vacantes_activas, puestos_buscados, tamano_empresa, origen_detalles, created_at, updated_at)
                   VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, NOW(), NOW())
                   ON DUPLICATE KEY UPDATE
                     empresa = IF(VALUES(empresa) != 'N/A' AND VALUES(empresa) != '', VALUES(empresa), empresa),
                     identidad_empresa_hash = COALESCE(identidad_empresa_hash, VALUES(identidad_empresa_hash)),
                     estado_identidad = COALESCE(VALUES(estado_identidad), estado_identidad),
                     giro_negocio = IF(VALUES(giro_negocio) != 'N/A' AND VALUES(giro_negocio) != '', VALUES(giro_negocio), giro_negocio),
                     director_nombre = IF(VALUES(director_nombre) != 'Dueño / Encargado' AND VALUES(director_nombre) != '', VALUES(director_nombre), director_nombre),
                     correo_corporativo = IF(VALUES(correo_corporativo) != 'N/A' AND VALUES(correo_corporativo) != '', VALUES(correo_corporativo), correo_corporativo),
                     telefono_fijo_oficina = IF(VALUES(telefono_fijo_oficina) != 'N/A' AND VALUES(telefono_fijo_oficina) != '', VALUES(telefono_fijo_oficina), telefono_fijo_oficina),
                     url_origen = IF(VALUES(url_origen) != 'N/A' AND VALUES(url_origen) != '', VALUES(url_origen), url_origen),
                     vacantes_activas = GREATEST(vacantes_activas, VALUES(vacantes_activas)),
                     puestos_buscados = IF(VALUES(puestos_buscados) != 'N/A' AND VALUES(puestos_buscados) != '', VALUES(puestos_buscados), puestos_buscados),
                     updated_at = NOW()"""

        query_rel = """INSERT INTO prospecto_organizacion
                       (prospecto_id, organizacion_id, user_id, estado_contacto, priority, created_at, updated_at)
                       VALUES (%s, %s, %s, %s, %s, NOW(), NOW())
                       ON DUPLICATE KEY UPDATE
                         updated_at = NOW()"""

        # Unidad de trabajo transaccional por empresa/lead (idempotente ante reintentos)
        for l in leads:
            if _hay_reinicio_comercial_activo():
                errores_estructurados.append({
                    "empresa": l.get('empresa'),
                    "fase": "lock_mid_run",
                    "error": "commercial_reset.lock detectado durante la corrida: escritura detenida."
                })
                break

            try:
                estado_id = l.get('estado_identidad') or (
                    'no_verificada' if es_nombre_puesto_no_verificado(l.get('empresa', '')) else 'parcial'
                )
                id_hash = l.get('identidad_empresa_hash')
                tel_wa = l.get('telefono_whatsapp')
                tel_fijo = l.get('telefono_fijo_oficina')

                p_id = None
                # 1. Resolver identidad verificable (teléfono o identidad_empresa_hash; NUNCA solo nombre)
                if tel_wa:
                    cursor.execute("SELECT id FROM prospectos_master WHERE telefono_whatsapp = %s LIMIT 1", (tel_wa,))
                    row = cursor.fetchone()
                    if row:
                        p_id = row[0]
                if not p_id and tel_fijo:
                    cursor.execute("SELECT id FROM prospectos_master WHERE telefono_fijo_oficina = %s LIMIT 1", (tel_fijo,))
                    row = cursor.fetchone()
                    if row:
                        p_id = row[0]
                if not p_id and id_hash and estado_id != 'no_verificada':
                    cursor.execute("SELECT id FROM prospectos_master WHERE identidad_empresa_hash = %s LIMIT 1", (id_hash,))
                    row = cursor.fetchone()
                    if row:
                        p_id = row[0]

                if p_id:
                    cursor.execute("""
                        UPDATE prospectos_master
                        SET identidad_empresa_hash = COALESCE(identidad_empresa_hash, %s),
                            vacantes_activas = GREATEST(vacantes_activas, %s),
                            puestos_buscados = IF(%s != 'N/A' AND %s != '', %s, puestos_buscados),
                            updated_at = NOW()
                        WHERE id = %s
                    """, (id_hash, l.get('vacantes_activas', 0), l.get('puestos_buscados', ''), l.get('puestos_buscados', ''), l.get('puestos_buscados', ''), p_id))
                else:
                    cursor.execute(query_master_upsert, (
                        l['empresa'], id_hash, estado_id, l['giro_negocio'], l['director_nombre'],
                        l['correo_corporativo'], tel_wa, tel_fijo, l['tamano_estimado'], l['ubicacion_local'],
                        l['url_origen'], l['fuente_descubrimiento'], l['vacantes_activas'], l['puestos_buscados'],
                        l['tamano_empresa'], l['origen_detalles']
                    ))
                    p_id = cursor.lastrowid
                    if not p_id and tel_wa:
                        cursor.execute("SELECT id FROM prospectos_master WHERE telefono_whatsapp = %s LIMIT 1", (tel_wa,))
                        row = cursor.fetchone()
                        p_id = row[0] if row else None

                if not p_id:
                    raise RuntimeError("No fue posible resolver el ID maestro de prospectos_master.")

                # 2. Persistir señales, vacantes y evidencias dentro de la misma transacción
                persistir_senal_y_evidencia(cursor, p_id, l)

                # 3. Persistir relación comercial por organización
                detalles = (l.get('origen_detalles') or '').lower()
                prioridad = l.get('priority')
                if not prioridad:
                    if l.get('fuente_descubrimiento') == 'empleo' and ('actividades manuales' in detalles or 'erp mencionado' in detalles or 'dolor manual:' in detalles or 'erp:' in detalles):
                        prioridad = 'alfa'
                    elif l.get('vacantes_activas'):
                        prioridad = 'bravo'
                    else:
                        prioridad = 'charlie'

                cursor.execute(query_rel, (
                    p_id,
                    l.get('organizacion_id'),
                    l.get('user_id'),
                    'pendiente',
                    prioridad
                ))

                conexion.commit()
                procesados_ok += 1
            except Exception as e_unit:
                conexion.rollback()
                err_item = {
                    "empresa": l.get('empresa'),
                    "fase": "persistencia_unidad",
                    "error": str(e_unit)
                }
                errores_estructurados.append(err_item)
                print(f"[BD] [-] Rollback en unidad '{l.get('empresa')}': {e_unit}")

        if errores_estructurados:
            print(f"[BD] [!] Persistencia completada con {len(errores_estructurados)} error(es); exitosos: {procesados_ok}/{total_encontrados}.")
        else:
            print(f"[BD] [+] {procesados_ok} unidades persistidas íntegramente.")
    except Error as e:
        errores_estructurados.append({"empresa": None, "fase": "conexion_mysql", "error": str(e)})
        print(f"[BD] [-] Error MySQL: {e}")
    finally:
        if 'conexion' in locals() and conexion.is_connected():
            cursor.close()
            conexion.close()
        if writer_lock_file:
            if fcntl is not None:
                fcntl.flock(writer_lock_file.fileno(), fcntl.LOCK_UN)
            writer_lock_file.close()

    return total_encontrados, min(nuevos_count, procesados_ok), errores_estructurados


def persistir_leads_con_reporte(leads):
    return _persistir_leads_impl(leads)


def persistir_leads(leads):
    total, nuevos, _ = _persistir_leads_impl(leads)
    return total, nuevos

if __name__ == "__main__":
    print("[*] Iniciando Extractor Google Maps de forma independiente...")
    giro_aleatorio = random.choice(GIROS)
    ciudad_aleatoria = random.choice(CIUDADES)
    
    leads = motor_google_places(giro_aleatorio, ciudad_aleatoria)
    leads_unicos = {l['telefono_whatsapp']: l for l in leads}.values()
    persistir_leads(list(leads_unicos))
