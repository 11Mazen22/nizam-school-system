@echo off
setlocal
title Nizam - Account Recovery Console
chcp 65001 >nul

rem Work from this folder regardless of where it was launched from.
cd /d "%~dp0"

rem Find a PHP runtime, in order of preference:
rem   1. a runtime bundled beside this console,
rem   2. the runtime that ships with the school installation one level up,
rem   3. php.exe on PATH.
set "PHP_EXE="
if exist "%~dp0runtime\php\php.exe" set "PHP_EXE=%~dp0runtime\php\php.exe"
if not defined PHP_EXE if exist "%~dp0..\runtime\php\php.exe" set "PHP_EXE=%~dp0..\runtime\php\php.exe"
if not defined PHP_EXE for %%P in (php.exe) do if not "%%~$PATH:P"=="" set "PHP_EXE=%%~$PATH:P"

if not defined PHP_EXE (
  echo.
  echo PHP was not found.
  echo Copy the runtime\php folder beside this console, or install PHP 8.1+.
  echo.
  pause
  exit /b 1
)

if not exist "%~dp0config.php" (
  echo.
  echo config.php is missing.
  echo Copy config.example.php to config.php and fill in the database details.
  echo See README-EN.md or README-AR.md.
  echo.
  pause
  exit /b 1
)

echo.
echo Starting the Recovery Console at http://127.0.0.1:8791/console.php
echo Keep this window open. Close it when you have finished.
echo.

"%PHP_EXE%" -d display_errors=0 -d log_errors=1 -S 127.0.0.1:8791 "%~dp0console.php"
set "RESULT=%ERRORLEVEL%"

echo.
echo The Recovery Console has stopped.
pause
exit /b %RESULT%
