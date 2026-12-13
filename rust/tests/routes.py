"""Compare the complete PHP route table to the versioned migration inventory."""

import csv
import io
import json
from pathlib import Path
import subprocess
import sys

root = Path(__file__).resolve().parents[2]
rows = json.loads(
    subprocess.check_output(["php", "artisan", "route:list", "--json"], cwd=root)
)
stages = {
    "1": "acc buscadorsentencias cumpleanos doc guiastelefonicas proc ttypp",
    "2": "confirm-password csrf-refresh dashboard forgot-password login profile register reset-password seguridad verify-email",
    "3": "/ addfuncionario guias backoffice/documentos migraunijud turno ausencias ausentismo",
    "4": "AdmAudv Monitor audiencias progra programacion backoffice/ttypp tabla2 tablas visita-carcel",
    "5": "SistOficioLibertades enviar-solicitud oficiolibertad oficios",
    "6": "insumos servicios backoffice/servicios bitacora-pruebas backoffice/bitacora-pruebas",
    "7": "audios-salas conversiones convertir-archivos backoffice/convertir-archivos",
    "8": "livewire storage up",
}
out = io.StringIO()
writer = csv.writer(out, lineterminator="\n")
writer.writerow(
    ["etapa", "estado", "metodo", "ruta", "nombre", "accion_php", "middleware"]
)
for row in rows:
    uri = row["uri"]
    stage = next(
        n
        for n, keys in stages.items()
        if any(uri == k or uri.startswith(k + "/") for k in keys.split())
    )
    state = (
        "candidato"
        if stage == "1"
        else "infraestructura" if stage == "8" else "pendiente"
    )
    writer.writerow(
        [
            stage,
            state,
            row["method"],
            "/" + uri.lstrip("/"),
            row["name"],
            row["action"],
            " + ".join(row["middleware"]),
        ]
    )
path = root / "rust" / "routes.csv"
if "--write" in sys.argv:
    path.write_text(out.getvalue())
elif path.read_text() != out.getvalue():
    raise SystemExit("Cambió el contrato PHP. Revisar antes de regenerar routes.csv.")
print(len(rows), "rutas de referencia")
