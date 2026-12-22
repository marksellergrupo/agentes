@echo off
rem Liga a Plataforma de Agentes Mark Seller: MySQL, site e fila dos agentes.
rem Para desligar, feche as janelas "Mark Seller - Site" e "Mark Seller - Agentes".
cd /d "%~dp0"
set PHP=C:\xampp\php\php.exe

echo A verificar o MySQL (porta 3900)...
netstat -ano | findstr /R /C:":3900 .*LISTENING" >nul
if not errorlevel 1 goto mysql_pronto

echo A ligar o MySQL do XAMPP...
start "Mark Seller - MySQL" /min cmd /c C:\xampp\mysql_start.bat
set /a TENTATIVAS=0
:esperar_mysql
timeout /t 2 /nobreak >nul
netstat -ano | findstr /R /C:":3900 .*LISTENING" >nul
if not errorlevel 1 goto mysql_pronto
set /a TENTATIVAS+=1
if %TENTATIVAS% lss 20 goto esperar_mysql
echo.
echo ERRO: o MySQL nao arrancou. Veja C:\xampp\mysql\data\mysql_error.log
echo ou ligue-o pelo painel do XAMPP e corra este ficheiro outra vez.
pause
exit /b 1

:mysql_pronto
echo O MySQL esta ligado.

echo A ligar o site em http://localhost:8000 ...
start "Mark Seller - Site" cmd /k "%PHP%" artisan serve --port=8000

echo A ligar a fila dos agentes...
start "Mark Seller - Agentes" cmd /k "%PHP%" artisan queue:work --timeout=1800 --tries=1

timeout /t 4 /nobreak >nul
start "" http://localhost:8000/agentes/
start "" http://localhost:8000/admin

echo.
echo Pronto. Pagina dos agentes: http://localhost:8000/agentes/
echo          Painel:            http://localhost:8000/admin
echo.
pause
