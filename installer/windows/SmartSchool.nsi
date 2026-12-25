; SmartSchool Windows installer (built by .github/workflows/windows-installer.yml)
Unicode true
!define APPNAME "SmartSchool"
!ifndef VERSION
  !define VERSION "0.1.0"
!endif
Name "${APPNAME}"
OutFile "SmartSchool-Setup.exe"
InstallDir "C:\SmartSchool"
RequestExecutionLevel admin
SetCompressor /SOLID lzma
!include "MUI2.nsh"
!include "LogicLib.nsh"
!define MUI_ABORTWARNING
!define MUI_FINISHPAGE_RUN
!define MUI_FINISHPAGE_RUN_TEXT "Open SmartSchool now (you will choose Offline or Online)"
!define MUI_FINISHPAGE_RUN_FUNCTION LaunchApp
!insertmacro MUI_PAGE_WELCOME
!insertmacro MUI_PAGE_LICENSE "build\app\LICENSE"
!insertmacro MUI_PAGE_DIRECTORY
!insertmacro MUI_PAGE_INSTFILES
!insertmacro MUI_PAGE_FINISH
!insertmacro MUI_UNPAGE_CONFIRM
!insertmacro MUI_UNPAGE_INSTFILES
!insertmacro MUI_LANGUAGE "English"

!define LAUNCH 'powershell.exe -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "$INSTDIR\SmartSchool.ps1"'

!macro StopSmartSchool
  ; Close a running SmartSchool (its PHP server locks files in $INSTDIR\php)
  nsExec::Exec `powershell.exe -NoProfile -ExecutionPolicy Bypass -Command "Get-CimInstance Win32_Process | Where-Object { ($$_.ExecutablePath -like '$INSTDIR\*') -or ($$_.CommandLine -like '*$INSTDIR\SmartSchool.ps1*') } | ForEach-Object { Stop-Process -Id $$_.ProcessId -Force -ErrorAction SilentlyContinue }; Start-Sleep -Seconds 2"`
!macroend

!macro ForEachCodeFolder ACTION
  !insertmacro ${ACTION} "app"
  !insertmacro ${ACTION} "bootstrap"
  !insertmacro ${ACTION} "config"
  !insertmacro ${ACTION} "lang"
  !insertmacro ${ACTION} "public"
  !insertmacro ${ACTION} "resources"
  !insertmacro ${ACTION} "routes"
  !insertmacro ${ACTION} "vendor"
  !insertmacro ${ACTION} "database\factories"
  !insertmacro ${ACTION} "database\migrations"
  !insertmacro ${ACTION} "database\packs"
  !insertmacro ${ACTION} "database\seeders"
!macroend

!macro KeepOld FOLDER
  ${If} ${FileExists} "$INSTDIR\previous\app\${FOLDER}\*.*"
    RMDir /r "$INSTDIR\app\${FOLDER}"
  ${ElseIf} ${FileExists} "$INSTDIR\app\${FOLDER}\*.*"
    ClearErrors
    Rename "$INSTDIR\app\${FOLDER}" "$INSTDIR\previous\app\${FOLDER}"
    ${If} ${Errors}
      StrCpy $1 "failed"
    ${EndIf}
  ${EndIf}
!macroend

!macro PutOldBack FOLDER
  ${If} ${FileExists} "$INSTDIR\previous\app\${FOLDER}\*.*"
    RMDir /r "$INSTDIR\app\${FOLDER}"
    Rename "$INSTDIR\previous\app\${FOLDER}" "$INSTDIR\app\${FOLDER}"
  ${EndIf}
!macroend

Function KeepOldVersion
  ${IfNot} ${FileExists} "$INSTDIR\app\.env"
    Return
  ${EndIf}
  ${If} ${FileExists} "$INSTDIR\previous\done.txt"
    nsExec::Exec '"$INSTDIR\php\php.exe" "$INSTDIR\app\artisan" eschool:update --finish'
    Pop $0
    RMDir /r "$INSTDIR\previous\app"
    ${IfNot} ${FileExists} "$INSTDIR\previous\app\*.*"
      RMDir /r "$INSTDIR\previous"
    ${EndIf}
  ${EndIf}
  StrCpy $1 ""
  ${If} ${FileExists} "$INSTDIR\previous\done.txt"
    StrCpy $1 "failed"
  ${Else}
    CreateDirectory "$INSTDIR\previous\app\database"
    ${IfNot} ${FileExists} "$INSTDIR\previous\app\artisan"
      CopyFiles /SILENT "$INSTDIR\app\artisan" "$INSTDIR\previous\app\artisan"
      CopyFiles /SILENT "$INSTDIR\app\composer.json" "$INSTDIR\previous\app\composer.json"
      CopyFiles /SILENT "$INSTDIR\app\composer.lock" "$INSTDIR\previous\app\composer.lock"
    ${EndIf}
    !insertmacro ForEachCodeFolder KeepOld
    ${If} $1 == "failed"
      !insertmacro ForEachCodeFolder PutOldBack
      RMDir /r "$INSTDIR\previous"
    ${EndIf}
  ${EndIf}
  ${If} $1 == "failed"
    MessageBox MB_OK|MB_ICONSTOP "SmartSchool could not be updated because another program is using its files. Nothing was changed.$\r$\n$\r$\nRestart the computer, then run this installer again before opening SmartSchool." /SD IDOK
    Abort
  ${EndIf}
FunctionEnd

Function LaunchApp
  Exec '${LAUNCH}'
FunctionEnd

Section "Install"
  SetOutPath "$INSTDIR"
  !insertmacro StopSmartSchool
  Call KeepOldVersion
  File "SmartSchool.ps1"
  File /r "build\php"
  File /r "build\app"
  ; Let phones and laptops on the school network reach SmartSchool (port 8000, private networks only)
  nsExec::Exec 'netsh advfirewall firewall delete rule name="SmartSchool"'
  nsExec::Exec 'netsh advfirewall firewall add rule name="SmartSchool" dir=in action=allow protocol=TCP localport=8000 profile=private,domain'
  ; The app writes to storage/ and database/
  nsExec::Exec 'icacls "$INSTDIR\app\storage" /grant *S-1-5-32-545:(OI)(CI)M /T /Q'
  nsExec::Exec 'icacls "$INSTDIR\app\bootstrap\cache" /grant *S-1-5-32-545:(OI)(CI)M /T /Q'
  nsExec::Exec 'icacls "$INSTDIR\app\database" /grant *S-1-5-32-545:(OI)(CI)M /T /Q'
  CreateShortcut "$DESKTOP\SmartSchool.lnk" "powershell.exe" '-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "$INSTDIR\SmartSchool.ps1"' "$INSTDIR\app\public\favicon.ico"
  CreateDirectory "$SMPROGRAMS\SmartSchool"
  CreateShortcut "$SMPROGRAMS\SmartSchool\SmartSchool.lnk" "powershell.exe" '-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "$INSTDIR\SmartSchool.ps1"' "$INSTDIR\app\public\favicon.ico"
  CreateShortcut "$SMPROGRAMS\SmartSchool\Uninstall SmartSchool.lnk" "$INSTDIR\Uninstall.exe"
  WriteUninstaller "$INSTDIR\Uninstall.exe"
  WriteRegStr HKLM "Software\Microsoft\Windows\CurrentVersion\Uninstall\SmartSchool" "DisplayName" "SmartSchool"
  WriteRegStr HKLM "Software\Microsoft\Windows\CurrentVersion\Uninstall\SmartSchool" "DisplayVersion" "${VERSION}"
  WriteRegStr HKLM "Software\Microsoft\Windows\CurrentVersion\Uninstall\SmartSchool" "UninstallString" '"$INSTDIR\Uninstall.exe"'
SectionEnd

Section "Uninstall"
  !insertmacro StopSmartSchool
  nsExec::Exec 'netsh advfirewall firewall delete rule name="SmartSchool"'
  Delete "$DESKTOP\SmartSchool.lnk"
  RMDir /r "$SMPROGRAMS\SmartSchool"
  ; School data (database, uploads) is kept in $INSTDIR\app\database and storage – only program files are removed.
  RMDir /r "$INSTDIR\php"
  Delete "$INSTDIR\SmartSchool.ps1"
  Delete "$INSTDIR\Uninstall.exe"
  DeleteRegKey HKLM "Software\Microsoft\Windows\CurrentVersion\Uninstall\SmartSchool"
SectionEnd
