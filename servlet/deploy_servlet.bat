@echo off
REM 1-click compile & deploy FloodServlet to XAMPP Tomcat (no Maven, no extra JARs!)
setlocal

set TOMCAT_HOME=C:\xampp\tomcat
set DEST=%TOMCAT_HOME%\webapps\banjirwatch-servlet
set SERVLET_JAR=%TOMCAT_HOME%\lib\servlet-api.jar

if not exist "%SERVLET_JAR%" (
    echo [ERROR] Cannot find %SERVLET_JAR%.
    pause
    exit /b 1
)

javac -cp ".;%SERVLET_JAR%" "%~dp0WEB-INF\classes\FloodServlet.java"
if errorlevel 1 (
    echo [ERROR] Compile failed.
    pause
    exit /b 1
)

mkdir "%DEST%\WEB-INF\classes" 2>nul
copy /Y "%~dp0WEB-INF\web.xml" "%DEST%\WEB-INF\web.xml" >nul
copy /Y "%~dp0WEB-INF\classes\FloodServlet.class" "%DEST%\WEB-INF\classes\FloodServlet.class" >nul

echo [DONE] Deployed! Open http://localhost:8080/banjirwatch-servlet/flood
pause
