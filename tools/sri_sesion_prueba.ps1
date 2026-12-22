<#
    PRUEBA: el servidor ingresa al SRI y la sesion abierta pasa a este PC por el portapapeles,
    para pegarla en la extension de prueba (tools\sri_sesion_prueba_extension).
    No guarda la sesion en ningun archivo y limpia el portapapeles al terminar.

    -Ruc    RUC de la empresa (debe tener la clave del SRI guardada en el sistema)
    -Local  hace el ingreso desde este PC en vez del servidor (solo para ensayar los pasos:
            NO demuestra nada, porque sale por la misma conexion)
#>
param(
    [Parameter(Mandatory = $true)][ValidatePattern('^\d{13}$')][string]$Ruc,
    [switch]$Local
)

$SRV         = 'root@24.199.83.113'
$RUTA_REMOTA = '/var/www/sistema'

if ($Local) {
    $php = 'C:\xampp\php\php.exe'
    $salida = & $php (Join-Path $PSScriptRoot 'sri_sesion_prueba.php') "--ruc=$Ruc"
} else {
    Write-Host 'Ingresando al SRI desde el servidor (puede tardar hasta 3 minutos)...' -ForegroundColor Cyan
    # Como www-data, igual que la anulacion: asi no quedan archivos de root en storage/.
    $salida = ssh $SRV "cd $RUTA_REMOTA && sudo -u www-data -H php tools/sri_sesion_prueba.php --ruc=$Ruc"
}
$codigo = $LASTEXITCODE
$sesion = $salida | Where-Object { $_ -like '{"cmg_sesion_sri"*' } | Select-Object -Last 1

if ($codigo -ne 0 -or -not $sesion) {
    Write-Host 'La prueba no obtuvo la sesion. Revise el mensaje de arriba.' -ForegroundColor Red
    exit 1
}

Set-Clipboard -Value $sesion
Write-Host ''
Write-Host 'SESION COPIADA. Ahora, en Chrome:' -ForegroundColor Green
Write-Host '  1. Clic en el icono de la extension "PRUEBA - Sesion SRI".'
Write-Host '  2. Pegue con Ctrl+V y pulse "Abrir Comprobantes recibidos".'
Write-Host ''
Read-Host 'Cuando ya la haya pegado, pulse Enter para limpiar el portapapeles' | Out-Null
Set-Clipboard -Value ' '
Write-Host 'Portapapeles limpio.'
