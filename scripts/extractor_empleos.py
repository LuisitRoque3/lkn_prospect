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
from extractor_inteligente import obtener_datos_places, enriquecer_gratis_primero

HEADERS_WEB = {
    "User-Agent": "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36",
    "Accept-Language": "es-MX,es;q=0.9"
}

def _extraer_sueldo_mensual(texto):
    """Extrae el sueldo mensual aproximado en MXN desde el texto de una vacante."""
    if not texto:
        return None
    matches = re.findall(r'\$\s*([0-9]{1,3}(?:[.,][0-9]{3})+|[0-9]{4,5})', texto)
    valores = []
    for m in matches:
        num_str = m.replace(',', '').replace('.', '')
        try:
            val = int(num_str)
            if 3000 <= val <= 150000:
                valores.append(val)
        except ValueError:
            continue
    return max(valores) if valores else None

def _analizar_viabilidad_vacante(titulo, descripcion, sueldo):
    """
    Aplica el Filtro de Descarte Inmediato de ventas-locknode:
    - Sueldo < $10,000 MXN -> descartar
    - Rol físico >80% (chofer, estiba, guardia, etc.) -> descartar
    Detecta dolor manual y ERP mencionado.
    """
    texto_completo = f"{titulo} {descripcion}".lower()

    if sueldo is not None and sueldo < 10000:
        return False, f"Sueldo menor a $10,000 MXN (${sueldo:,})", [], []

    # Descartar si el título o descripción corresponde a rol físico operativo
    titulo_lower = titulo.lower()
    if any(rol in titulo_lower for rol in ROLES_FISICOS_DESCARTE):
        return False, f"Rol físico descartado ({titulo})", [], []

    dolores = [t for t in TERMINOS_DOLOR_MANUAL if t in texto_completo]
    erps = [e.upper() for e in ERPS_CONOCIDOS if re.search(rf'\b{re.escape(e)}\b', texto_completo)]

    return True, "Viable", list(dict.fromkeys(dolores)), list(dict.fromkeys(erps))

def _obtener_detalle_vacante(url_oferta):
    """Entra a la página de la oferta en Computrabajo para extraer descripción y sueldo."""
    if not url_oferta:
        return "", None
    if url_oferta.startswith('/'):
        url_oferta = f"https://mx.computrabajo.com{url_oferta}"
    try:
        resp = requests.get(url_oferta, headers=HEADERS_WEB, timeout=10)
        if resp.status_code != 200:
            return "", None
        soup = BeautifulSoup(resp.text, 'html.parser')
        desc_elem = soup.select_one('div.box_detail') or soup.select_one('[data-offers-grid-detail]') or soup.find('main')
        texto = desc_elem.get_text(" ", strip=True) if desc_elem else soup.get_text(" ", strip=True)
        sueldo = _extraer_sueldo_mensual(texto)
        return texto[:3000], sueldo
    except Exception:
        return "", None

def buscar_vacantes_web(giro, ciudad):
    """
    Busca vacantes activas de Puestos Puente en Computrabajo México,
    entra al detalle cuando es posible y aplica el filtro de viabilidad Locknode.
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

                # Evitar falsos positivos donde company_name sea igual al título o confidencial
                if (
                    not company_name
                    or len(company_name) <= 2
                    or company_name.lower() == job_title.lower()
                    or any(x in company_name.lower() for x in ["confidencial", "anonim", "importante empresa", "empresa líder"])
                ):
                    continue

                card_text = card.get_text(" ", strip=True)
                sueldo_card = _extraer_sueldo_mensual(card_text)

                desc, sueldo_det = _obtener_detalle_vacante(href)
                sueldo = sueldo_det or sueldo_card

                viable, motivo, dolores, erps = _analizar_viabilidad_vacante(job_title, desc or card_text, sueldo)
                if not viable:
                    print(f"   [DESCARTADA] {company_name} | {job_title} -> {motivo}")
                    continue

                url_full = f"https://mx.computrabajo.com{href}" if href and href.startswith('/') else (href or url)
                vacantes_viables.append({
                    'empresa': company_name,
                    'puesto': job_title,
                    'ciudad': ciudad,
                    'sueldo': sueldo,
                    'dolores': dolores,
                    'erps': erps,
                    'url_vacante': url_full
                })
                time.sleep(0.3)
            except Exception:
                continue
    except Exception as e:
        print(f"[-] Error al consultar Computrabajo: {e}")

    print(f"[EMPLEOS] {len(vacantes_viables)} vacantes viables tras filtro Locknode.")
    return vacantes_viables

def _construir_detalles_locknode(emp):
    sueldo = emp.get('sueldo')
    dolores = emp.get('dolores') or []
    erps = emp.get('erps') or []

    partes = [f"Vacante: {emp['puesto']}"]
    if sueldo:
        costo_anual = int(sueldo * 12 * 1.36)
        partes.append(f"Sueldo: ${sueldo:,} MXN/mes (Costo patronal ~${costo_anual:,}/año vs Locknode $74,800 llave / $13,650 mes)")
    if erps:
        partes.append(f"ERP: {', '.join(erps)}")
    if dolores:
        partes.append(f"Dolor manual: {', '.join(dolores[:4])}")
    if emp.get('url_vacante'):
        partes.append(f"Enlace: {emp['url_vacante']}")

    return " | ".join(partes)

def motor_empleos_y_enriquecimiento(giro, ciudad):
    """
    Busca vacantes de Puestos Puente filtradas, deduplica contra BD,
    enriquece primero gratis y solo usa Google Places si sigue sin teléfono.
    """
    empresas_contratando = buscar_vacantes_web(giro, ciudad)
    leads_enriquecidos = []

    empresas_existentes = set()
    try:
        conexion_check = mysql.connector.connect(**DB_CONFIG)
        cursor_check = conexion_check.cursor()
        cursor_check.execute("SELECT LOWER(TRIM(empresa)) FROM prospectos_master")
        empresas_existentes = {r[0] for r in cursor_check.fetchall() if r[0]}
        cursor_check.close()
        conexion_check.close()
    except Exception as e:
        print(f"[-] Error al consultar empresas existentes: {e}")

    for emp in empresas_contratando:
        nombre_empresa = emp['empresa']
        if nombre_empresa.lower().strip() in empresas_existentes:
            print(f"[ENRIQUECER] Omitiendo '{nombre_empresa}' (ya existe en BD).")
            continue

        # 1. Fuentes gratuitas primero (MexicoPymes + sitio web oficial)
        gratis = enriquecer_gratis_primero(nombre_empresa, ciudad)
        telefono = gratis.get('telefono')
        correo = gratis.get('correo', 'N/A')
        web = gratis.get('web', 'N/A')
        direccion = ciudad

        # 2. Solo si sigue sin teléfono, gastar 1 llamada de Google Places (con tope diario)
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

        if not telefono and (web == 'N/A' or not web):
            continue

        dominio = urlparse(web if web.startswith('http') else f"https://{web}").netloc.replace('www.', '') if web and web != 'N/A' else 'N/A'
        leads_enriquecidos.append({
            'empresa': nombre_empresa,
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
            'origen_detalles': _construir_detalles_locknode(emp)
        })
        print(f"[ENRIQUECER] [+] Lead Locknode listo: {nombre_empresa} | Tel: {telefono or 'N/A'}")

    return leads_enriquecidos

if __name__ == "__main__":
    import sys
    import os
    sys.path.append(os.path.dirname(os.path.abspath(__file__)))
    from extractor_inteligente import persistir_leads

    print("[*] Iniciando Extractor de Puestos Puente (ventas-locknode)...")
    giro_aleatorio = random.choice(GIROS)
    ciudad_aleatoria = random.choice(CIUDADES)

    leads = motor_empleos_y_enriquecimiento(giro_aleatorio, ciudad_aleatoria)
    persistir_leads(leads)
