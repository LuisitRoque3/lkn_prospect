import sys
import os
import random
import traceback
import json
import mysql.connector
from mysql.connector import Error

# Asegurar que se puedan importar módulos locales
sys.path.append(os.path.dirname(os.path.abspath(__file__)))

from config import GIROS, CIUDADES, DB_CONFIG, ACTIVAR_GOOGLE_MAPS_FALLBACK
from extractor_inteligente import motor_google_places, persistir_leads_con_reporte, generar_identidad_empresa
from extractor_empleos import motor_empleos_y_enriquecimiento
from extractor_denue import motor_denue_y_enriquecimiento

def actualizar_estado_motor(estado):
    try:
        base_dir = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
        storage_dir = os.path.join(base_dir, 'storage', 'app')
        if not os.path.exists(storage_dir):
            os.makedirs(storage_dir)
        status_file = os.path.join(storage_dir, 'motor_status.txt')
        import datetime
        now_str = datetime.datetime.now().isoformat()
        with open(status_file, 'w') as f:
            f.write(f"{estado}|{now_str}")
    except Exception as e:
        print(f"[-] Error al actualizar estado del motor: {e}")

def obtener_configuraciones_activas():
    """
    Obtiene las tareas de extracción activas configuradas por las organizaciones desde la BD.
    """
    configs = []
    try:
        conexion = mysql.connector.connect(**DB_CONFIG)
        cursor = conexion.cursor(dictionary=True)
        cursor.execute("SELECT id, organizacion_id, giro, ciudad FROM configuraciones_extraccion WHERE estado = 1")
        configs = cursor.fetchall()
    except Exception as e:
        print(f"[-] Error al consultar configuraciones_extraccion: {e}")
    finally:
        if 'conexion' in locals() and conexion.is_connected():
            cursor.close()
            conexion.close()
    return configs

def registrar_inicio_historial(tipo, giro, ciudad, organizacion_id):
    try:
        conexion = mysql.connector.connect(**DB_CONFIG)
        cursor = conexion.cursor()
        query = """INSERT INTO historial_extracciones 
                   (tipo, giro, ciudad, organizacion_id, estado, created_at, updated_at) 
                   VALUES (%s, %s, %s, %s, 'ejecutando', NOW(), NOW())"""
        cursor.execute(query, (tipo, giro, ciudad, organizacion_id))
        conexion.commit()
        historial_id = cursor.lastrowid
        return historial_id
    except Exception as e:
        print(f"[-] Error al registrar inicio de historial: {e}")
        return None
    finally:
        if 'conexion' in locals() and conexion.is_connected():
            cursor.close()
            conexion.close()

def registrar_fin_historial(historial_id, leads_encontrados, leads_nuevos, estado='completado', error_msg=None):
    if not historial_id:
        return
    try:
        conexion = mysql.connector.connect(**DB_CONFIG)
        cursor = conexion.cursor()
        query = """UPDATE historial_extracciones 
                   SET leads_encontrados = %s, leads_nuevos = %s, estado = %s, error_mensaje = %s, updated_at = NOW() 
                   WHERE id = %s"""
        cursor.execute(query, (leads_encontrados, leads_nuevos, estado, error_msg, historial_id))
        conexion.commit()
    except Exception as e:
        print(f"[-] Error al registrar fin de historial: {e}")
    finally:
        if 'conexion' in locals() and conexion.is_connected():
            cursor.close()
            conexion.close()

def registrar_ejecucion_omitida(motivo):
    """
    Registra explícitamente en historial_extracciones cuando el cron automático
    se omite por ausencia de configuraciones activas, evitando generar leads huérfanos.
    """
    try:
        conexion = mysql.connector.connect(**DB_CONFIG)
        cursor = conexion.cursor()
        query = """INSERT INTO historial_extracciones
                   (tipo, giro, ciudad, leads_encontrados, leads_nuevos, estado, error_mensaje, organizacion_id, created_at, updated_at)
                   VALUES ('automatica', 'N/A', 'N/A', 0, 0, 'omitido', %s, NULL, NOW(), NOW())"""
        cursor.execute(query, (motivo,))
        conexion.commit()
    except Exception as e:
        print(f"[-] Error al registrar ejecución omitida: {e}")
    finally:
        if 'conexion' in locals() and conexion.is_connected():
            cursor.close()
            conexion.close()

def esta_saturado(giro, ciudad, organizacion_id=None):
    """
    Verifica en el historial de extracciones si la combinación está saturada.
    Criterio: Las últimas 3 ejecuciones completadas en los últimos 30 días
    de esta combinación de giro/ciudad tienen un porcentaje de duplicados >= 90%.
    """
    import datetime
    try:
        conexion = mysql.connector.connect(**DB_CONFIG)
        cursor = conexion.cursor(dictionary=True)
        
        limite_fecha = (datetime.datetime.now() - datetime.timedelta(days=30)).strftime('%Y-%m-%d %H:%M:%S')
        
        if organizacion_id:
            query = """SELECT leads_encontrados, leads_nuevos 
                       FROM historial_extracciones 
                       WHERE giro = %s AND ciudad = %s AND estado = 'completado' AND created_at >= %s AND organizacion_id = %s
                       ORDER BY created_at DESC LIMIT 3"""
            cursor.execute(query, (giro, ciudad, limite_fecha, organizacion_id))
        else:
            query = """SELECT leads_encontrados, leads_nuevos 
                       FROM historial_extracciones 
                       WHERE giro = %s AND ciudad = %s AND estado = 'completado' AND created_at >= %s AND organizacion_id IS NULL
                       ORDER BY created_at DESC LIMIT 3"""
            cursor.execute(query, (giro, ciudad, limite_fecha))
            
        runs = cursor.fetchall()
        cursor.close()
        conexion.close()
        
        # Se requieren al menos 3 corridas en los últimos 30 días para determinar saturación
        if len(runs) < 3:
            return False
            
        for r in runs:
            encontrados = r.get('leads_encontrados', 0)
            nuevos = r.get('leads_nuevos', 0)
            if encontrados == 0:
                return False
            duplicados = encontrados - nuevos
            tasa_duplicados = duplicados / encontrados
            if tasa_duplicados < 0.90:
                return False
                
        return True
    except Exception as e:
        print(f"[-] Error al verificar saturación: {e}")
        return False

def deduplicar_leads_corrida(todos_los_leads):
    """
    Deduplica registros idénticos dentro de una misma corrida sin descartar
    múltiples vacantes o señales distintas pertenecientes a una misma empresa.
    """
    leads_dict = {}
    for idx, l in enumerate(todos_los_leads):
        company_key = l.get('telefono_whatsapp') or l.get('telefono_fijo_oficina')
        if not company_key:
            identidad = l.get('identidad_empresa_hash') or generar_identidad_empresa(
                l.get('empresa', ''),
                l.get('ubicacion_local', ''),
                l.get('url_origen', '')
            )
            l['identidad_empresa_hash'] = identidad
            company_key = f"id_{identidad}" if identidad else f"unverified_{idx}"

        sen_est = l.get('senal_estructurada') or {}
        vac = sen_est.get('vacante') or l.get('vacante_data') or {}
        sen = sen_est or l.get('senal_data') or {}
        vac_disc = vac.get('hash_dedup') or vac.get('external_id') or vac.get('url_original') or vac.get('titulo_puesto')
        sen_disc = sen.get('hash_dedup') or sen.get('titulo')

        if vac_disc:
            key = f"{company_key}::vac::{vac_disc}"
        elif sen_disc:
            key = f"{company_key}::sen::{sen_disc}"
        else:
            key = company_key

        leads_dict[key] = l
    return list(leads_dict.values())


def ejecutar_extraccion_para_combinacion(giro, ciudad, organizacion_id=None, tipo='automatica'):
    print("=" * 60)
    print(f"[*] PROCESANDO TAREA DE EXTRACCIÓN ({tipo.upper()})")
    print(f"[*] Giro Elegido: {giro.upper()}")
    print(f"[*] Ciudad Elegida: {ciudad.upper()}")
    print(f"[*] Organización Destino (ID): {organizacion_id}")
    print("=" * 60)
    
    historial_id = registrar_inicio_historial(tipo, giro, ciudad, organizacion_id)
    todos_los_leads = []
    
    try:
        # --- FASE 1: VACANTES DE EMPLEO (Computrabajo) ---
        print("\n[*] [FASE 1] Iniciando búsqueda de Empleos (Computrabajo)...")
        try:
            leads_empleos = motor_empleos_y_enriquecimiento(giro, ciudad)
            todos_los_leads.extend(leads_empleos)
        except Exception as e:
            print(f"[-] Fallo en Módulo Empleos: {e}")

        # --- FASE 2: DENUE INEGI ---
        print("\n[*] [FASE 2] Iniciando búsqueda en DENUE (INEGI)...")
        try:
            leads_denue = motor_denue_y_enriquecimiento(giro, ciudad)
            todos_los_leads.extend(leads_denue)
        except Exception as e:
            print(f"[-] Fallo en Módulo DENUE: {e}")

        # --- DETECTAR SI SE REQUIERE GOOGLE MAPS ---
        # Evaluar cuántos leads nuevos tenemos de las fuentes gratuitas antes de ir a Google
        telefonos_fases = []
        for l in todos_los_leads:
            val = l.get('telefono_whatsapp') or l.get('telefono_fijo_oficina')
            if val:
                telefonos_fases.append(val)
        
        nuevos_estimados = len(telefonos_fases)
        
        if telefonos_fases:
            try:
                conexion_check = mysql.connector.connect(**DB_CONFIG)
                cursor_check = conexion_check.cursor()
                format_strings = ','.join(['%s'] * len(telefonos_fases))
                if organizacion_id:
                    query = f"""SELECT telefono_whatsapp, telefono_fijo_oficina 
                               FROM prospectos_scrapping 
                               WHERE (telefono_whatsapp IN ({format_strings}) OR telefono_fijo_oficina IN ({format_strings})) AND organizacion_id = %s"""
                    cursor_check.execute(query, tuple(telefonos_fases) + tuple(telefonos_fases) + (organizacion_id,))
                else:
                    query = f"""SELECT telefono_whatsapp, telefono_fijo_oficina 
                               FROM prospectos_scrapping 
                               WHERE (telefono_whatsapp IN ({format_strings}) OR telefono_fijo_oficina IN ({format_strings})) AND organizacion_id IS NULL"""
                    cursor_check.execute(query, tuple(telefonos_fases) + tuple(telefonos_fases))
                
                existentes = set()
                for r in cursor_check.fetchall():
                    if r[0]: existentes.add(r[0])
                    if r[1]: existentes.add(r[1])
                
                nuevos_estimados = len([t for t in telefonos_fases if t not in existentes])
                cursor_check.close()
                conexion_check.close()
            except Exception as e:
                print(f"[-] Error al estimar nuevos leads de fases gratuitas: {e}")

        print(f"[*] Leads nuevos estimados de fuentes gratuitas: {nuevos_estimados}")
        
        ejecutar_maps = ACTIVAR_GOOGLE_MAPS_FALLBACK
        if not ejecutar_maps:
            print("[*] [AHORRO API] Fase 3 (Google Maps genérico) desactivada por configuración.")
        elif nuevos_estimados >= 10:
            print("[*] Se alcanzó la meta de 10 leads nuevos con fuentes gratuitas. Se omite Google Maps.")
            ejecutar_maps = False
        elif esta_saturado(giro, ciudad, organizacion_id):
            print("[*] [SATURACIÓN] La combinación está saturada en Google Maps. Se omite Google Maps.")
            ejecutar_maps = False
            
        if ejecutar_maps:
            # --- FASE 3: GOOGLE MAPS ---
            print("\n[*] [FASE 3] Iniciando búsqueda en Google Maps...")
            try:
                leads_maps = motor_google_places(giro, ciudad)
                todos_los_leads.extend(leads_maps)
            except Exception as e:
                print(f"[-] Fallo en Módulo Google Maps: {e}")
                traceback.print_exc()

        # --- PROCESAMIENTO E INYECCIÓN ---
        if todos_los_leads:
            # Asignar el organizacion_id y limpiar user_id (para que pertenezca a nivel grupal)
            for lead in todos_los_leads:
                lead['organizacion_id'] = organizacion_id
                lead['user_id'] = None
                
            # Eliminar duplicados en esta corrida conservando múltiples vacantes distintas por empresa
            leads_finales = deduplicar_leads_corrida(todos_los_leads)
            
            print(f"\n[*] Guardando {len(leads_finales)} leads únicos...")
            total_encontrados, nuevos_count, errores = persistir_leads_con_reporte(leads_finales)
            if errores:
                estado_fin = 'parcial' if nuevos_count > 0 else 'error'
                registrar_fin_historial(
                    historial_id,
                    total_encontrados,
                    nuevos_count,
                    estado=estado_fin,
                    error_msg=json.dumps(errores, ensure_ascii=False)
                )
            else:
                registrar_fin_historial(historial_id, total_encontrados, nuevos_count, estado='completado')
        else:
            print("\n[-] No se obtuvieron leads para esta combinación.")
            registrar_fin_historial(historial_id, 0, 0, estado='completado')
            
    except Exception as e:
        err_msg = traceback.format_exc()
        print(f"[-] Error grave en la corrida: {e}")
        registrar_fin_historial(historial_id, 0, 0, estado='error', error_msg=err_msg)

def parse_param(param_str, fallback_catalog):
    """
    Intenta decodificar un campo como array JSON.
    Si falla, lo devuelve como una lista de un solo elemento (fallback para texto plano antiguo).
    Si está vacío, devuelve el catálogo por defecto.
    """
    if not param_str:
        return fallback_catalog
    try:
        data = json.loads(param_str)
        if isinstance(data, list) and len(data) > 0:
            return data
        return [str(param_str)]
    except (json.JSONDecodeError, TypeError):
        return [str(param_str)]

def obtener_siguiente_combinacion(organizacion_id, giros, ciudades):
    """
    Determina la siguiente combinación (giro, ciudad) a procesar basándose en el historial.
    Prioriza las combinaciones que nunca se han ejecutado o las que llevan más tiempo sin ejecutarse (Round-Robin).
    """
    if not giros or not ciudades:
        return None, None
        
    import datetime
    
    # Generar todos los pares posibles
    pares_posibles = [(g, c) for g in giros for c in ciudades]
    
    try:
        conexion = mysql.connector.connect(**DB_CONFIG)
        cursor = conexion.cursor(dictionary=True)
        
        # Obtener la fecha de la última ejecución completada o con error para cada par de la organización
        if organizacion_id:
            query = """SELECT giro, ciudad, MAX(created_at) as ultimo_uso 
                       FROM historial_extracciones 
                       WHERE organizacion_id = %s
                       GROUP BY giro, ciudad"""
            cursor.execute(query, (organizacion_id,))
        else:
            query = """SELECT giro, ciudad, MAX(created_at) as ultimo_uso 
                       FROM historial_extracciones 
                       WHERE organizacion_id IS NULL
                       GROUP BY giro, ciudad"""
            cursor.execute(query)
            
        rows = cursor.fetchall()
        cursor.close()
        conexion.close()
        
        # Mapear las últimas ejecuciones
        ultimo_uso_map = {}
        for r in rows:
            key = (r['giro'].lower().strip(), r['ciudad'].lower().strip())
            ultimo_uso_map[key] = r['ultimo_uso']
            
        # Evaluar cada par y asignarle su fecha de último uso
        pares_evaluados = []
        for g, c in pares_posibles:
            key = (g.lower().strip(), c.lower().strip())
            ultimo_uso = ultimo_uso_map.get(key)
            if ultimo_uso is None:
                # Si nunca se ha usado, asignarle una fecha muy antigua
                fecha_sort = datetime.datetime(1970, 1, 1)
            else:
                fecha_sort = ultimo_uso
            pares_evaluados.append((fecha_sort, g, c))
            
        # Ordenar por fecha de último uso (ascendente: los más viejos o nunca usados primero)
        pares_evaluados.sort(key=lambda x: x[0])
        
        if pares_evaluados:
            return pares_evaluados[0][1], pares_evaluados[0][2]
            
    except Exception as e:
        print(f"[-] Error al calcular siguiente combinación por historial: {e}")
        
    # Fallback a random si algo falla
    return random.choice(giros), random.choice(ciudades)

def main():
    base_dir = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    reset_lock = os.path.join(base_dir, 'storage', 'app', 'commercial_reset.lock')
    if os.path.exists(reset_lock):
        motivo = "Ejecución suspendida: existe un reinicio comercial en curso (commercial_reset.lock)."
        print(f"[*] {motivo}")
        registrar_ejecucion_omitida(motivo)
        return

    actualizar_estado_motor("ejecutando")
    estado_final = "completado"
    try:
        # Soporte para argumentos manuales: python orquestador.py "giro" "ciudad" [organizacion_id]
        if len(sys.argv) > 2:
            giro_arg = sys.argv[1]
            ciudad_arg = sys.argv[2]
            org_arg = int(sys.argv[3]) if len(sys.argv) > 3 and sys.argv[3].isdigit() else None
            ejecutar_extraccion_para_combinacion(giro_arg, ciudad_arg, organizacion_id=org_arg, tipo='manual')
            return

        # Consultar tareas programadas por organizaciones en la base de datos
        tareas_activas = obtener_configuraciones_activas()

        if tareas_activas:
            print(f"[*] Se encontraron {len(tareas_activas)} tareas programadas activas.")
            for tarea in tareas_activas:
                # Decodificar giros y ciudades (soporta múltiples en JSON o texto simple antiguo)
                giros_disponibles = parse_param(tarea['giro'], GIROS)
                ciudades_disponibles = parse_param(tarea['ciudad'], CIUDADES)

                # Elegir la siguiente combinación según Round-Robin determinista
                giro_elegido, ciudad_elegida = obtener_siguiente_combinacion(
                    tarea['organizacion_id'],
                    giros_disponibles,
                    ciudades_disponibles
                )

                ejecutar_extraccion_para_combinacion(
                    giro=giro_elegido,
                    ciudad=ciudad_elegida,
                    organizacion_id=tarea['organizacion_id'],
                    tipo='automatica'
                )
        else:
            motivo = "Ejecución automática omitida: no existen tareas activas en configuraciones_extraccion."
            print(f"[*] {motivo}")
            registrar_ejecucion_omitida(motivo)
            estado_final = "omitido"
    finally:
        actualizar_estado_motor(estado_final)

if __name__ == "__main__":
    main()
