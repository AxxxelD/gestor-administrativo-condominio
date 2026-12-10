@echo off
chcp 65001 >nul
title Condominio - Servidor de Produccion
pushd "%~dp0"
node iniciar-produccion.mjs
if errorlevel 1 pause
popd
