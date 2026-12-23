@echo off
REM Starts the ML anomaly detection service on http://127.0.0.1:5001
cd /d "%~dp0"
call .venv\Scripts\activate.bat
python app.py
pause
