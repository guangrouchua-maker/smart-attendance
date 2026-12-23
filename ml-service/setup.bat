@echo off
REM One-time setup: creates a Python virtual environment, installs packages,
cd /d "%~dp0"
REM Use the Windows Python launcher (py) if present, so Anaconda's python is not picked by mistake
set "PY=python"
where py >nul 2>nul && set "PY=py -3"
echo Using: %PY%
%PY% --version || goto :error
%PY% -m venv .venv || goto :error
call .venv\Scripts\activate.bat
python -m pip install --upgrade pip
pip install -r requirements.txt || goto :error
python generate_dataset.py || goto :error
python train.py || goto :error
python evaluate.py || goto :error
echo.
echo Setup complete. Start the service with start.bat
pause
goto :eof
:error
echo Setup failed - see the message above.
pause
exit /b 1
