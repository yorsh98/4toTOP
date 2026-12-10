@echo off
REM ============================================================================
REM Scheduler de Laravel (notificaciones, recordatorios y demas tareas de routes/console.php)
REM
REM Crear la tarea (CMD como Administrador). Corre cada minuto, aunque no haya sesion iniciada:
REM   schtasks /create /tn "4toTOP Scheduler" /tr "C:\xampp\htdocs\4toTOP\scripts\windows\scheduler-task.bat" /sc minute /mo 1 /ru SYSTEM /rl HIGHEST /f
REM
REM IMPORTANTE: esta tarea REEMPLAZA a cualquier tarea programada que llame directamente
REM a comandos de notificaciones (notificaciones:cumpleanos, ausentismo, ttypp,
REM visita-carcel, etc.). Eliminar esas tareas para no duplicar envios:
REM   schtasks /delete /tn "NOMBRE_DE_LA_TAREA_VIEJA" /f
REM Las horas de cada comando las define routes/console.php.
REM La cola la procesa queue-worker.bat (tarea aparte).
REM ============================================================================

set "PROJECT=C:\xampp\htdocs\4toTOP"
set "PHP=C:\xampp\php\php.exe"
set "LOG=%PROJECT%\storage\logs\scheduler-task.log"

cd /d "%PROJECT%"

echo ================================ >> "%LOG%"
echo Ejecutando scheduler: %date% %time% >> "%LOG%"

"%PHP%" artisan schedule:run >> "%LOG%" 2>&1
echo ExitCode schedule:run: %ERRORLEVEL% >> "%LOG%"
