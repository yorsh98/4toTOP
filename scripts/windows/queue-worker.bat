@echo off
REM ============================================================================
REM Worker permanente de la cola (envia las notificaciones que deja el scheduler)
REM
REM Crear la tarea al iniciar el sistema (CMD como Administrador):
REM   schtasks /create /tn "4toTOP Queue Worker" /tr "C:\xampp\htdocs\4toTOP\scripts\windows\queue-worker.bat" /sc onstart /ru SYSTEM /rl HIGHEST /f
REM
REM Despues, en el Programador de tareas (GUI), abrir la tarea > pestana Configuracion:
REM   - "Si la tarea ya se esta ejecutando": seleccionar "No iniciar una nueva instancia".
REM   - Desmarcar "Detener la tarea si se ejecuta durante mas de: 3 dias".
REM   (schtasks con flags simples no permite cambiar estas dos opciones.)
REM
REM Debe existir UN UNICO worker de este tipo. No crear otra tarea que lo lance
REM ni correr queue:work a mano en paralelo: se pisarian los trabajos largos (OCR).
REM
REM Cada hora (--max-time=3600) el worker termina y el bucle lo reinicia, asi se
REM recarga el codigo tras un deploy. Se deja el --timeout por defecto (60 s) porque
REM los jobs largos declaran su propio $timeout (p. ej. ConvertFile). Sin
REM --stop-when-empty: tiene que seguir vivo para los reintentos con backoff.
REM ============================================================================

set "PROJECT=C:\xampp\htdocs\4toTOP"
set "PHP=C:\xampp\php\php.exe"
set "LOG=%PROJECT%\storage\logs\queue-worker.log"

cd /d "%PROJECT%"

REM Conexion y nombre de cola desde la config de Laravel (respeta config:cache).
REM Si falla, quedan los valores por defecto.
set "QCONN=database"
set "QNAME=default"
for /f "usebackq delims=" %%A in (`"%PHP%" artisan tinker --execute^="echo config('notifications_v2.queue.connection');" 2^>nul`) do set "QCONN=%%A"
for /f "usebackq delims=" %%A in (`"%PHP%" artisan tinker --execute^="echo config('notifications_v2.queue.name');" 2^>nul`) do set "QNAME=%%A"

REM Si la cola de notificaciones no es "default", se atiende primero y luego default
if /i "%QNAME%"=="default" (set "QUEUES=default") else (set "QUEUES=%QNAME%,default")

echo ================================ >> "%LOG%"
echo Worker iniciado: %date% %time% - conexion=%QCONN% colas=%QUEUES% >> "%LOG%"

:loop
"%PHP%" artisan queue:work %QCONN% --queue=%QUEUES% --sleep=3 --max-time=3600 >> "%LOG%" 2>&1
echo ExitCode queue:work: %ERRORLEVEL% - %date% %time% >> "%LOG%"
timeout /t 5 /nobreak >nul
goto loop
