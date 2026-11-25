#!/usr/bin/env python3
"""
Informe de integridad de datos (SOLO LECTURA) — LockNode Intelligence Fase 0.6.
No ejecuta fusiones, actualizaciones ni eliminaciones.
"""
import json
import os
import sys
import datetime
import mysql.connector

sys.path.append(os.path.dirname(os.path.abspath(__file__)))
from config import DB_CONFIG


def ejecutar_diagnostico(output_json=None):
    conn = mysql.connector.connect(**DB_CONFIG)
    cur = conn.cursor(dictionary=True)

    reporte = {
        "generado_en": datetime.datetime.now().isoformat(),
        "solo_lectura": True,
        "resumen_general": {},
        "huerfanos_sin_organizacion": {},
        "duplicados_por_nombre": {},
        "relaciones_en_duplicados": {},
        "criterios_identificacion": {},
    }

    try:
        # 0. Resumen general
        cur.execute("""
            SELECT
                (SELECT COUNT(*) FROM prospectos_master) AS total_master,
                (SELECT COUNT(*) FROM prospecto_organizacion) AS total_relaciones,
                (SELECT COUNT(*) FROM prospecto_organizacion WHERE organizacion_id IS NULL) AS relaciones_sin_org,
                (SELECT COUNT(*) FROM organizaciones) AS total_organizaciones
        """)
        reporte["resumen_general"] = cur.fetchone()

        # 1. Informe de registros sin organización
        cur.execute("""
            SELECT
                pm.fuente_descubrimiento,
                po.estado_contacto,
                COUNT(*) AS total,
                MIN(po.created_at) AS primera_fecha,
                MAX(po.created_at) AS ultima_fecha
            FROM prospecto_organizacion po
            JOIN prospectos_master pm ON pm.id = po.prospecto_id
            WHERE po.organizacion_id IS NULL
            GROUP BY pm.fuente_descubrimiento, po.estado_contacto
            ORDER BY total DESC
        """)
        desglose_huerfanos = cur.fetchall()

        cur.execute("""
            SELECT
                pm.giro_negocio,
                COUNT(*) AS total
            FROM prospecto_organizacion po
            JOIN prospectos_master pm ON pm.id = po.prospecto_id
            WHERE po.organizacion_id IS NULL
            GROUP BY pm.giro_negocio
            ORDER BY total DESC
        """)
        huerfanos_por_giro = cur.fetchall()

        reporte["huerfanos_sin_organizacion"] = {
            "total": reporte["resumen_general"]["relaciones_sin_org"],
            "por_fuente_y_estado": desglose_huerfanos,
            "por_giro": huerfanos_por_giro,
        }

        # 2. Grupos de nombres empresariales repetidos en prospectos_master
        cur.execute("""
            SELECT
                COUNT(*) AS total_grupos_duplicados,
                COALESCE(SUM(cnt), 0) AS total_filas_implicadas,
                COALESCE(SUM(cnt - 1), 0) AS filas_excedentes_potenciales
            FROM (
                SELECT LOWER(TRIM(empresa)) AS emp_norm, COUNT(*) AS cnt
                FROM prospectos_master
                WHERE empresa IS NOT NULL AND TRIM(empresa) != ''
                GROUP BY LOWER(TRIM(empresa))
                HAVING COUNT(*) > 1
            ) t
        """)
        resumen_dups = cur.fetchone()

        cur.execute("""
            SELECT
                LOWER(TRIM(empresa)) AS empresa_normalizada,
                COUNT(*) AS repeticiones,
                COUNT(DISTINCT NULLIF(TRIM(telefono_whatsapp), '')) AS telefonos_distintos,
                COUNT(DISTINCT NULLIF(NULLIF(TRIM(url_origen), ''), 'N/A')) AS dominios_distintos,
                COUNT(DISTINCT NULLIF(TRIM(ubicacion_local), '')) AS ubicaciones_distintas
            FROM prospectos_master
            WHERE empresa IS NOT NULL AND TRIM(empresa) != ''
            GROUP BY LOWER(TRIM(empresa))
            HAVING COUNT(*) > 1
            ORDER BY repeticiones DESC, empresa_normalizada ASC
            LIMIT 30
        """)
        top_dups = cur.fetchall()

        reporte["duplicados_por_nombre"] = {
            "resumen": resumen_dups,
            "top_30_grupos": top_dups,
        }

        # 3. Relaciones comerciales asociadas a posibles duplicados
        cur.execute("""
            SELECT
                po.organizacion_id,
                po.estado_contacto,
                COUNT(*) AS total_relaciones
            FROM prospecto_organizacion po
            JOIN prospectos_master pm ON pm.id = po.prospecto_id
            JOIN (
                SELECT LOWER(TRIM(empresa)) AS emp_norm
                FROM prospectos_master
                WHERE empresa IS NOT NULL AND TRIM(empresa) != ''
                GROUP BY emp_norm
                HAVING COUNT(*) > 1
            ) dup ON LOWER(TRIM(pm.empresa)) = dup.emp_norm
            GROUP BY po.organizacion_id, po.estado_contacto
            ORDER BY po.organizacion_id, total_relaciones DESC
        """)
        rel_en_dups = cur.fetchall()

        cur.execute("""
            SELECT COUNT(*) AS masters_compartidos_multi_org
            FROM (
                SELECT prospecto_id
                FROM prospecto_organizacion
                WHERE organizacion_id IS NOT NULL
                GROUP BY prospecto_id
                HAVING COUNT(DISTINCT organizacion_id) > 1
            ) x
        """)
        multi_org = cur.fetchone()["masters_compartidos_multi_org"]

        reporte["relaciones_en_duplicados"] = {
            "masters_compartidos_multi_org": multi_org,
            "distribucion_por_org_y_estado": rel_en_dups,
        }

        # 4. Criterios de identificación disponibles en prospectos_master
        cur.execute("""
            SELECT
                COUNT(*) AS total,
                SUM(empresa IS NOT NULL AND TRIM(empresa) != '') AS con_nombre,
                SUM(url_origen IS NOT NULL AND TRIM(url_origen) != '' AND UPPER(TRIM(url_origen)) != 'N/A') AS con_dominio,
                SUM(ubicacion_local IS NOT NULL AND TRIM(ubicacion_local) != '') AS con_ubicacion,
                SUM(telefono_whatsapp IS NOT NULL AND TRIM(telefono_whatsapp) != '') AS con_telefono_whatsapp,
                SUM(telefono_fijo_oficina IS NOT NULL AND TRIM(telefono_fijo_oficina) != '') AS con_telefono_fijo,
                SUM(correo_corporativo IS NOT NULL AND TRIM(correo_corporativo) != '' AND UPPER(TRIM(correo_corporativo)) != 'N/A') AS con_correo,
                SUM(
                    (telefono_whatsapp IS NULL OR TRIM(telefono_whatsapp) = '')
                    AND (telefono_fijo_oficina IS NULL OR TRIM(telefono_fijo_oficina) = '')
                ) AS sin_ningun_telefono
            FROM prospectos_master
        """)
        cobertura = cur.fetchone()

        cur.execute("""
            SELECT COUNT(*) AS grupos_mismo_dominio
            FROM (
                SELECT LOWER(TRIM(url_origen)) AS dom, COUNT(*) AS c
                FROM prospectos_master
                WHERE url_origen IS NOT NULL AND TRIM(url_origen) != '' AND UPPER(TRIM(url_origen)) != 'N/A'
                GROUP BY LOWER(TRIM(url_origen))
                HAVING COUNT(*) > 1
            ) d
        """)
        mismo_dominio = cur.fetchone()["grupos_mismo_dominio"]

        reporte["criterios_identificacion"] = {
            "cobertura_campos": cobertura,
            "grupos_con_mismo_dominio": mismo_dominio,
            "criterio_recomendado_identidad": [
                "1. Dominio corporativo normalizado (cuando existe y no es genérico)",
                "2. Teléfono normalizado (WhatsApp o fijo) como identificador de contacto",
                "3. Nombre empresarial normalizado + ciudad/entidad (cuando no hay dominio)",
                "4. En Fase 1: RFC o clave DENUE/CLEE cuando provenga de INEGI"
            ]
        }

    finally:
        cur.close()
        conn.close()

    serializado = json.dumps(reporte, indent=2, ensure_ascii=False, default=str)
    if output_json:
        os.makedirs(os.path.dirname(output_json), exist_ok=True)
        with open(output_json, 'w', encoding='utf-8') as f:
            f.write(serializado)
    print(serializado)
    return reporte


if __name__ == "__main__":
    base_dir = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
    default_out = os.path.join(base_dir, 'storage', 'app', 'audit_reports', 'integridad_fase0.json')
    out_path = sys.argv[1] if len(sys.argv) > 1 else default_out
    ejecutar_diagnostico(output_json=out_path)
