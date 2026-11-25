# --- CONFIGURACIÓN COMPARTIDA DEL MOTOR DE EXTRACCIÓN ---
import os

def _cargar_env_externo():
    """
    Carga pares KEY=VALUE desde archivos externos ignorados por Git
    (.env raíz y scripts/.env.local) sin sobreescribir variables ya exportadas
    en el entorno del proceso.
    """
    base_dir = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    rutas = [
        os.path.join(base_dir, '.env'),
        os.path.join(os.path.dirname(os.path.abspath(__file__)), '.env.local'),
    ]
    for ruta in rutas:
        if not os.path.isfile(ruta):
            continue
        try:
            with open(ruta, 'r', encoding='utf-8') as f:
                for line in f:
                    line = line.strip()
                    if not line or line.startswith('#') or '=' not in line:
                        continue
                    k, v = line.split('=', 1)
                    k = k.strip()
                    v = v.strip().strip('"').strip("'")
                    if k and k not in os.environ:
                        os.environ[k] = v
        except OSError:
            continue

_cargar_env_externo()

# Configuración de Base de Datos (desde variables de entorno / .env / scripts/.env.local)
DB_CONFIG = {
    'host': os.getenv('LKN_DB_HOST') or os.getenv('DB_HOST', '127.0.0.1'),
    'database': os.getenv('LKN_DB_DATABASE') or os.getenv('DB_DATABASE', 'dbScrap'),
    'user': os.getenv('LKN_DB_USERNAME') or os.getenv('DB_USERNAME', ''),
    'password': os.getenv('LKN_DB_PASSWORD') or os.getenv('DB_PASSWORD', '')
}

# Llaves de API (configuradas externamente fuera del repositorio)
GOOGLE_PLACES_API_KEY = os.getenv('LKN_GOOGLE_PLACES_API_KEY', '')
JOOBLE_API_KEY = os.getenv('LKN_JOOBLE_API_KEY', '')
DENUE_API_TOKEN = os.getenv('LKN_DENUE_API_TOKEN', '')

# Control de Costos Google Places API (Tope diario duro de llamadas HTTP)
MAX_GOOGLE_PLACES_CALLS_DIA = int(os.getenv('LKN_MAX_GOOGLE_PLACES_CALLS_DIA', '15'))
ACTIVAR_GOOGLE_MAPS_FALLBACK = os.getenv('LKN_ACTIVAR_GOOGLE_MAPS_FALLBACK', 'false').lower() == 'true' # Desactivado en automático para priorizar vacantes y fuentes gratuitas

# Matriz de Prospección Locknode (Puestos Puente + Dolor Manual)
PUESTOS_PUENTE = [
    "Controlador de inventarios",
    "Auxiliar de compras",
    "Ejecutivo de trafico",
    "Analista de cobranza",
    "Analista de sell out",
    "Auxiliar administrativo de ventas",
    "Asistente de gestion y control"
]

TERMINOS_DOLOR_MANUAL = [
    "excel avanzado", "tablas dinamicas", "tablas dinámicas", "buscarv", "xlookup",
    "conciliacion", "conciliación", "cruce de informacion", "cruce de información",
    "captura de folios", "wip", "reportes diarios", "vaciado de datos", "macro", "macros"
]

ERPS_CONOCIDOS = [
    "sap", "odoo", "contpaqi", "contpaq", "microsip", "intelisis",
    "kepler", "sai", "biwo", "oracle", "netsuite", "dynamics", "adminpaq", "aspel"
]

ROLES_FISICOS_DESCARTE = [
    "chofer", "repartidor", "estiba", "carga y descarga", "guardia de seguridad",
    "velador", "ayudante general", "montacarguista", "operador de unidad",
    "cobranza domiciliaria", "mensajero", "limpieza", "intendencia"
]


# Catálogo de Giros a Mapear
GIROS = [
    "transporte y logística",
    "instalaciones eléctricas",
    "talleres mecánicos",
    "agencias de seguridad privada",
    "climatización y aire acondicionado",
    "servicios de limpieza industrial",
    "construcción y contratistas",
    "distribuidores mayoristas"
]

# Catálogo de Ciudades
CIUDADES = [
    "CDMX", "Monterrey", "Guadalajara", "Puebla", "Tijuana", 
    "Leon", "Querétaro", "Toluca", "San Luis Potosí", "Mérida", 
    "Aguascalientes", "Saltillo", "Hermosillo", "Mexicali", "Culiacán", "Chihuahua"
]
