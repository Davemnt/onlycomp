@echo off
REM Levanta el sitio con PHP en http://localhost:8000 (para probar la tienda y el panel)
cd /d "%~dp0"
set "PHP=php"
where php >nul 2>nul || for /d %%D in ("%LOCALAPPDATA%\Microsoft\WinGet\Packages\PHP.PHP.*") do set "PHP=%%D\php.exe"
echo.
echo   Tienda: http://localhost:8000/tienda/
echo   Admin:  http://localhost:8000/admin/
echo.
echo   Para detenerlo, cerra esta ventana.
echo.
start "" "http://localhost:8000/admin/"
"%PHP%" -S localhost:8000
pause
