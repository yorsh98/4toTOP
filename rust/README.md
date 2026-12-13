# Migración de 4toTOP a Laravel Rust

**Estado al 13 de diciembre de 2026.** Siete consultas candidatas a piloto. PHP sigue atendiendo todo por defecto. La rama parte de `9bdc933d611f4fdf2dab31632ef501dea16b8e56`. No se han desplegado cambios ni ejecutado migraciones contra una base institucional.

## Qué se puede probar

La aplicación Rust usa [Laravel Rust](https://github.com/laravel/rust-framework) 0.3.0 para el servidor, el enrutamiento y el middleware. SQLx usa MariaDB con parámetros enlazados y una cuenta de lectura. PHP conserva el ciclo de sesión, la validación de cuentas, los archivos, las escrituras, las migraciones, las colas y las tareas programadas.

| Ruta | Comportamiento implementado | Riesgo que se comprueba |
|---|---|---|
| /cumpleanos | Orden anual, marca del día, 29 de febrero, estilos originales | Excluir correo, año de nacimiento y bajas |
| /ttypp | Fecha local, navegación, detalle y orden descendente | Prioridad de fecha explícita y límites UTC en días de 23 y 25 horas |
| /acc | Agrupación, búsqueda y distintivo de red interna | Enlaces inactivos, protocolos y credenciales en URL |
| /doc y /proc | Catálogos separados, formato y filtro | Publicación, bajas, rutas de archivos y escape |
| /guiastelefonicas | Búsqueda, paginación, institución y orden | El RUT queda fuera de la consulta, la búsqueda y el orden |
| /buscadorsentencias | Instancia, búsqueda por RIT y año, paginación y orden | Separadores, límites de búsqueda y campos admitidos |

El inventario [routes.csv](routes.csv) contiene las 74 entradas de Artisan, con método, acción, nombre y middleware. Hay 66 entradas de aplicación y ocho de infraestructura. La ruta de salud Rust existe por separado. El inventario HTTP no refleja las acciones internas de los 46 archivos PHP en app/Livewire ni los trabajos de consola.

## Reproducir la validación

Usar Linux como usuario sin privilegios en una copia desechable sin configuración de producción ni archivos .env locales. Se probaron PHP 8.4, MariaDB 11.8, Rust 1.100.1, Python 3.12 y Playwright 1.62. Se requieren Composer, Node, npm, OpenSSL, rustfmt, Clippy, mariadb-install-db, mariadbd y el cliente mariadb. Reservar los puertos locales 3399 y 8811 a 8813. Ejecutar en la raíz del repositorio.

```bash
composer install
npm ci
npm run build
rustup component add rustfmt clippy
python -m venv /tmp/top-e2e-venv
source /tmp/top-e2e-venv/bin/activate
python -m pip install playwright==1.62.0
python -m playwright install chromium --only-shell
bash rust/validate.sh
```

Si ya hay un Chromium compatible, definir CHROMIUM con su ruta absoluta. MARIADB_BASE admite un prefijo distinto de /usr. El script arranca una instancia temporal, genera claves y cuentas efímeras, ejecuta Pest en sistoficiolibertades_test y prepara top_e2e_test con las migraciones reales y datos sintéticos. Rust recibe acceso SELECT a esa segunda base. Al terminar se elimina el directorio temporal. Un fallo devuelve un código distinto de cero. No se requiere un servicio de correo.

El script compara la tabla de rutas con el inventario. Si una ruta cambia, revisar permisos y etapa antes de actualizar tests/routes.py y ejecutar `APP_ENV=testing python rust/tests/routes.py --write` desde la raíz. El inventario es un control de cambios de PHP. La comparación funcional se ejecuta aparte en tests/e2e.py.

## Piloto interno y reversión

1. En un entorno de integración aislado, mantener el servidor PHP y sus recursos públicos. Usar una copia sintética con las 49 migraciones y sesiones de MariaDB en UTC. Verificar la zona histórica de created_at antes de usar datos heredados.
2. Iniciar Rust en el mismo espacio de red que PHP. Inyectar TOP_READ_URL mediante el gestor de secretos con un usuario limitado a SELECT sobre las seis tablas necesarias. Configurar APP_KEY propia de Rust y APP_URL=http://127.0.0.1:8811. Ejecutar `cd rust && cargo run --locked -- serve --host 127.0.0.1 --port 8811`. Mantener el puerto exclusivo del host de pruebas. El servicio aislado carece de la sesión PHP. No exponerlo como entrada pública.
3. Comprobar /up y una consulta real. /up comprueba el proceso, no la conexión SQL. En PHP establecer TOP_RUST_READS=doc y recargar su configuración. Visitar /doc desde PHP y verificar X-Top-Renderer con valor rust. Ampliar la lista por nombre sin la barra inicial, separado por comas, solo después de revisar cada interfaz. Los recursos /storage, /css, /fonts e /img continúan en PHP o su servidor estático.
4. El middleware únicamente acepta GET de la lista interna. Reenvía los parámetros permitidos sin copiar cookies ni cabeceras de autenticación. Rechaza redirecciones y contenido distinto de HTML. Ante error de conexión, respuesta no válida o espera superior a cinco segundos, PHP vuelve a generar la vista. Registrar solo ruta y motivo. Evitar guardar búsquedas, respuestas, nombres y números de causa en registros del servicio y del proxy.
5. Para revertir, vaciar TOP_RUST_READS en PHP, recargar la configuración y comprobar la ausencia de la cabecera. Después detener Rust. En esta fase no hay escrituras que reconciliar. Nunca extender este reintento a POST o PATCH.

## Plan de sustitución

Cada etapa comienza con pruebas del contrato PHP sobre datos sintéticos, seguidas de una prueba Rust que falle, implementación mínima, refactorización y comparación en navegador. Probar casos permitidos y rechazados, no solo el camino exitoso. Cada operación de escritura debe tener un único responsable, una clave de idempotencia cuando corresponda y una prueba de reversión antes de cambiar el tráfico.

| Etapa | Entradas | Entrega y condición de salida |
|---|---:|---|
| 1. Lecturas | 7 | Completar equivalencia visual, revisar búsquedas y archivos en móvil y escritorio. Comparar resultados y latencias con volúmenes representativos. |
| 2. Identidad | 14 | Registrar políticas Spatie y excepciones de AppServiceProvider. Verificar aprobación, suspensión inmediata, cierre de sesión, bloqueo, CSRF, origen, enlaces firmados, roles y auditoría. Mantener sesiones PHP hasta probar la transición. |
| 3. Portada y personal | 9 | Migrar turnos, funcionarios, ausencias, documentos y catálogo UNIJUD. Probar fechas de Santiago, cambios parciales, acceso por rol, archivos y trazabilidad. |
| 4. Operación diaria | 12 | Audiencias, monitor, programación, TTyPP y visitas. Conciliar cambios simultáneos, historial, exportaciones Excel y destinatarios con correo simulado. |
| 5. Oficios y libertades | 7 | Reproducir reglas de solicitantes y reutilización de folios. Validar dos altas concurrentes, cancelación, reintento y conciliación transaccional. |
| 6. Inventarios | 12 | Probar existencias, movimientos atómicos, importaciones repetidas, reportes, mapa y bitácora. Recuperar la planilla de referencia en un entorno autorizado. |
| 7. Archivos y audio | 5 | Aislar conversiones, cuotas, temporales y vencimiento de descargas. Comparar páginas, texto, duración y errores con herramientas externas instaladas. |
| 8. Infraestructura | 8 | Sustituir dependencias Livewire y Volt, servir activos, migrar tareas y colas. Probar reanudación y evitar doble envío antes de retirar PHP. |

**Trabajo transversal.** Mantener PHP como dueño del esquema hasta validar copias restaurables y evolución compatible. Inventariar acciones de componentes, eventos, notificaciones y comandos. Contrastar routes/console.php, incluidas las tareas de cumpleaños, ausentismo, TTyPP, visitas, limpieza y clima. Mantener deshabilitados los comandos ya desactivados. Para cada cambio de dueño, detener el productor antiguo, drenar trabajos, comprobar el registro de operaciones y solo entonces habilitar el nuevo. Si se requiere volver atrás, detener el productor nuevo y conciliar operaciones ya confirmadas antes de reactivar el anterior.

## Evidencia y límites

- La ejecución final de validate.sh pasó con ocho pruebas Rust, 85 pruebas PHP y 419 aserciones PHP, Pint, rustfmt y Clippy con avisos tratados como errores. Playwright comprobó respuestas de PHP, Rust y el puente PHP a Rust para las siete consultas. Chromium ejecutó búsquedas, navegación por fecha, detalle, restricciones de rutas y revisión de ancho a 390 píxeles.
- En la ejecución general de Pest previa al puente pasaron 887 pruebas, se omitieron 19 y fallaron seis. Dos de esas seis pasaron al repetirlas con OpenCV. Siguen sin pasar tres conversiones de LibreOffice y la importación que requiere docs/ETL AF modificado.xlsx, ausente en la revisión. Las omisiones incluyen integraciones opcionales de OCR y pdf2docx. La ejecución dirigida posterior al puente no reemplaza la general.
- Las vistas Rust emplean HTML y formularios GET. Se conservan los recursos originales de cumpleaños. Las otras vistas tienen diferencias con Blade y Livewire en distribución, filtros y detalle. La prueba de ancho no verifica equivalencia visual. El buscador de sentencias presenta columnas separadas y las guías se filtran al enviar el formulario. Las consultas en URL requieren una política de registros y de historial antes del piloto.
- El piloto depende del mismo host de PHP. No se han medido carga ni tiempos p95, ni verificado con datos institucionales. La transición de identidad, la autorización de escrituras y la retirada de PHP siguen pendientes.
