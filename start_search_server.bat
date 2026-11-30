@echo off
chcp 65001 >nul
title SOAP Search Backend + Tunnels
color 0A

echo ====================================
echo  SOAP Search Backend + Tunnels
echo ====================================
echo.
echo Backend: http://localhost:8090
echo.
echo Search sources: Google, Bing, Brave,
echo                DDG, mwmbl, r.jina.ai
echo.
echo Active tunnel: CloudPub
echo  - https://comely-profound-jennet.cloudpub.ru
echo.
echo Note: SSH tunnels (Serveo, localhost.run, Pinggy)
echo       unreliable from Russia - use VPS instead!
echo.
echo See VPS_DEPLOY_TUTORIAL.md for Oracle Cloud setup.
echo.

cd /d C:\Users\yandhiev\mailru-2010

echo [1/2] Starting Node.js backend on port 8090...
start "SOAP Backend" /min cmd /c "node search_backend.js 8090"
timeout /t 2 /nobreak >nul

echo [2/2] Starting CloudPub tunnel...
start "CloudPub" /min cmd /c "cd /d C:\Users\yandhiev\mailru-2010 && ^"C:\Program Files\cloudpub\cloudpub.exe^" run"

echo.
echo ====================================
echo Services started!
echo CloudPub: https://comely-profound-jennet.cloudpub.ru
echo Sources: Google, Bing, Brave, DDG, mwmbl, Jina
echo ====================================
echo.
echo For stable 24/7 access deploy to VPS:
echo See VPS_DEPLOY_TUTORIAL.md
echo.

pause
