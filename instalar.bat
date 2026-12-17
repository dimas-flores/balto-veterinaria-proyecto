@echo off
rem BALTO en Windows: doble clic. Solo necesita Docker Desktop abierto.
cd /d "%~dp0"
docker info >nul 2>&1 || (echo Abre Docker Desktop, espera a que diga "Engine running" y vuelve a ejecutar. & pause & exit /b 1)
if not exist .env docker run --rm -v "%cd%:/w" -w /w python:3-alpine python scripts/init-env.py || (echo No se pudo crear .env & pause & exit /b 1)
echo La primera vez tarda varios minutos...
docker compose up -d --build || (echo. & echo Algo fallo. Manda una captura de esta ventana. & pause & exit /b 1)
echo.
echo Listo: http://localhost:8080
echo Usuario y clave de administrador: archivo .env (DRUPAL_ADMIN_USER y DRUPAL_ADMIN_PASSWORD)
start http://localhost:8080
pause
