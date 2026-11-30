@echo off
chcp 65001 >nul
title SOAP Search Backend + Multiple Tunnels
color 0A

echo ====================================
echo  SOAP Search Backend + Tunnels
echo ====================================
echo.
echo Backend: http://localhost:8090
echo.
echo Search sources: Google, Bing, Brave Search,
echo                DuckDuckGo, mwmbl, Wikipedia
echo.
echo Public URLs (working in Russia):
echo  1. CloudPub:     https://comely-profound-jennet.cloudpub.ru
echo  2. LocalTunnel:  https://eager-sloths-exist.loca.lt
echo.

cd /d C:\Users\yandhiev\mailru-2010

echo [1/3] Starting Node.js backend on port 8090...
start "SOAP Backend" /min cmd /c "node search_backend.js 8090"
timeout /t 2 /nobreak >nul

echo [2/3] Starting CloudPub tunnel (serversoap)...
start "CloudPub" /min cmd /c "cd /d C:\Users\yandhiev\mailru-2010 && ^"C:\Program Files\cloudpub\cloudpub.exe^" run"
timeout /t 1 /nobreak >nul

echo [3/3] Starting LocalTunnel...
start "LocalTunnel" /min cmd /c "cd /d C:\Users\yandhiev\mailru-2010 && lt --port 8090"

echo.
echo ====================================
echo All services started!
echo Search randomly uses CloudPub or LocalTunnel
echo Sources: Google, Bing, Brave, DDG, mwmbl, Wiki
echo ====================================
echo.

pause
