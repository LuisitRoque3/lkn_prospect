import time
import random
import requests
from urllib.parse import urlparse
import mysql.connector
from mysql.connector import Error
from config import DB_CONFIG, GOOGLE_PLACES_API_KEY, DENUE_API_TOKEN, CIUDADES, GIROS
from extractor_inteligente import obtener_datos_places, enriquecer_gratis_primero

# Mapeo de ciudades a códigos de entidad federativa de México (INEGI)
ENTIDADES_INEGI = {
    "CDMX": "09",
    "Monterrey": "19", # Nuevo León
    "Guadalajara": "14", # Jalisco
    "Puebla": "21",
    "Tijuana": "02", # Baja California
    "Leon": "11", # Guanajuato
    "Querétaro": "22",
    "Toluca": "15", # Estado de México
    "San Luis Potosí": "24",
    "Mérida": "31", # Yucatán
    "Aguascalientes": "01",
    "Saltillo": "05", # Coahuila
    "Hermosillo": "26", # Sonora
    "Mexicali": "02",
    "Culiacán": "25", # Sinaloa
    "Chihuahua": "08"
}

def consultar_denue_inegi(giro, ciudad):
    """
    Busca empresas registradas formalmente en el DENUE del INEGI.
    """
    entidad_code = ENTIDADES_INEGI.get(ciudad, "00") # "00" busca a nivel nacional
    print(f"\n[DENUE] Buscando negocios de '{giro}' en '{ciudad}' (Entidad: {entidad_code})...")
    
    # Adaptar giro a términos de búsqueda simplificados para el DENUE
    termino_busqueda = giro
    if "logística" in giro: termino_busqueda = "logistica"
    elif "eléctricas" in giro: termino_busqueda = "electricas"
    elif "mecánicos" in giro: termino_busqueda = "mecanico"
    elif "seguridad" in giro: termino_busqueda = "seguridad"
    
    # URL de la API del DENUE para búsqueda por actividad y entidad federativa
    # /BuscarEntidad/{termino}/{entidad}/{inicio}/{fin}/{token}
    url = f"https://www.inegi.org.mx/app/api/denue/v1/consulta/BuscarEntidad/{termino_busqueda}/{entidad_code}/1/20/{DENUE_API_TOKEN}"
    
    empresas_denue = []
    try:
        response = requests.get(url, timeout=15)
        if response.status_code == 200:
            results = response.json()
            # A veces la API retorna mensajes de error en formato JSON si el token no es válido o no hay registros
            if isinstance(results, list):
                for r in results:
                    nombre = r.get('Nombre') or r.get('Razon_social')
                    tamano = r.get('Estrato') or 'No especificado'
                    direccion = f"{r.get('Calle', '')} {r.get('Num_Exterior', '')}, {r.get('Colonia', '')}, {r.get('Municipio', '')}, {ciudad}"
                    
                    if nombre and len(nombre) > 2:
                        empresas_denue.append({
                            'empresa': nombre,
                            'tamano_empresa': tamano,
                            'direccion': direccion,
                            'ciudad': ciudad,
                            'telefono_denue': (r.get('Telefono') or '').strip() or None,
                            'correo_denue': (r.get('Correo_e') or '').strip() or None,
                            'web_denue': (r.get('Sitio_internet') or '').strip() or None
                        })
            else:
                print(f"[DENUE] Advertencia o error de la API: {results}")
    except Exception as e:
        print(f"[-] Error al consultar la API del DENUE: {e}")
        
    print(f"[DENUE] Encontró {len(empresas_denue)} empresas formales en el registro.")
    return empresas_denue

def motor_denue_y_enriquecimiento(giro, ciudad):
    """
    Ejecuta el flujo: consulta el DENUE, aprovecha datos nativos + fuentes gratuitas,
    deduplica contra prospectos_master y solo usa Google Places si sigue sin teléfono.
    """
    empresas_denue = consultar_denue_inegi(giro, ciudad)
    leads_enriquecidos = []

    # Pre-cargar empresas existentes en la BD para no gastar API en duplicados
    empresas_existentes = set()
    try:
        conexion_check = mysql.connector.connect(**DB_CONFIG)
        cursor_check = conexion_check.cursor()
        cursor_check.execute("SELECT LOWER(TRIM(empresa)) FROM prospectos_master")
        empresas_existentes = {r[0] for r in cursor_check.fetchall() if r[0]}
        cursor_check.close()
        conexion_check.close()
    except Exception as e:
        print(f"[-] Error al consultar empresas existentes en DENUE: {e}")

    for emp in empresas_denue:
        nombre_empresa = emp['empresa']
        if nombre_empresa.lower().strip() in empresas_existentes:
            continue

        tamano = emp['tamano_empresa']
        telefono = emp.get('telefono_denue')
        correo = emp.get('correo_denue')
        web = emp.get('web_denue')
        direccion = emp['direccion']

        # 1. Intentar fuentes gratuitas primero si falta teléfono o web
        if not telefono or not web:
            gratis = enriquecer_gratis_primero(nombre_empresa, ciudad, telefono, correo, web)
            telefono = gratis.get('telefono') or telefono
            correo = gratis.get('correo') if gratis.get('correo') != 'N/A' else correo
            web = gratis.get('web') if gratis.get('web') != 'N/A' else web

        # 2. Solo si sigue sin teléfono, consultar Google Places (con tope diario)
        if not telefono:
            print(f"\n[ENRIQUECER DENUE] Sin teléfono gratis para '{nombre_empresa}', consultando Google Places...")
            query = f"{nombre_empresa} {ciudad}"
            try:
                results, _ = obtener_datos_places(query, max_results=1)
                if results:
                    best_match = results[0]
                    telefono = best_match.get('formatted_phone_number') or telefono
                    web = best_match.get('website') or web
                    direccion = best_match.get('formatted_address', direccion)
                time.sleep(0.35)
            except Exception as e:
                print(f"[-] Error enriqueciendo lead de DENUE {nombre_empresa}: {e}")

        if telefono:
            dominio = urlparse(web if web and web.startswith('http') else f"https://{web}").netloc.replace('www.', '') if web and web != 'N/A' else 'N/A'
            leads_enriquecidos.append({
                'empresa': nombre_empresa,
                'giro_negocio': giro,
                'director_nombre': 'Dueño / Encargado',
                'correo_corporativo': correo or 'N/A',
                'telefono_whatsapp': telefono,
                'tamano_estimado': tamano,
                'ubicacion_local': direccion,
                'url_origen': dominio,
                'fuente_descubrimiento': 'denue',
                'vacantes_activas': 0,
                'puestos_buscados': 'N/A',
                'tamano_empresa': tamano,
                'origen_detalles': "Registro oficial DENUE (INEGI)"
            })
            print(f"[DENUE] [+] Lead listo: {nombre_empresa} | Tel: {telefono}")

    return leads_enriquecidos

if __name__ == "__main__":
    import sys
    import os
    sys.path.append(os.path.dirname(os.path.abspath(__file__)))
    from extractor_inteligente import persistir_leads
    
    print("[*] Iniciando Extractor DENUE-INEGI de forma independiente...")
    giro_aleatorio = random.choice(GIROS)
    ciudad_aleatoria = random.choice(CIUDADES)
    
    leads = motor_denue_y_enriquecimiento(giro_aleatorio, ciudad_aleatoria)
    leads_unicos = {l['telefono_whatsapp']: l for l in leads}.values()
    persistir_leads(list(leads_unicos))
