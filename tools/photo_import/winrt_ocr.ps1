# Decodes photos (JPEG/PNG/HEIC, EXIF orientation applied) with Windows Imaging,
# optionally saves a normalised JPEG copy, and runs the built-in Windows OCR engine.
# Read-only on the source photos. Called by phase1.py; one JSON result per job.
#
# Jobs file: one job per line, tab-separated:  id <TAB> sourcePath <TAB> outJpg (or "-") <TAB> outJson
param(
    [Parameter(Mandatory)][string]$Jobs,
    [int]$MaxSide = 2600
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Runtime.WindowsRuntime
$null = [Windows.Storage.StorageFile, Windows.Storage, ContentType = WindowsRuntime]
$null = [Windows.Storage.StorageFolder, Windows.Storage, ContentType = WindowsRuntime]
$null = [Windows.Graphics.Imaging.BitmapDecoder, Windows.Graphics.Imaging, ContentType = WindowsRuntime]
$null = [Windows.Graphics.Imaging.BitmapEncoder, Windows.Graphics.Imaging, ContentType = WindowsRuntime]
$null = [Windows.Media.Ocr.OcrEngine, Windows.Foundation, ContentType = WindowsRuntime]

$asTaskOp = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
    $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' })[0]
$asTaskAction = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
    $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction' })[0]

function Wait-Op($op, [type]$t) {
    $task = $asTaskOp.MakeGenericMethod($t).Invoke($null, @($op))
    try { $task.Wait(-1) | Out-Null } catch { throw $task.Exception.InnerException }
    $task.Result
}
function Wait-Action($op) {
    $task = $asTaskAction.Invoke($null, @($op))
    try { $task.Wait(-1) | Out-Null } catch { throw $task.Exception.InnerException }
}

function Get-DateTaken($decoder) {
    try {
        $props = Wait-Op ($decoder.BitmapProperties.GetPropertiesAsync([string[]]@('System.Photo.DateTaken'))) ([Windows.Graphics.Imaging.BitmapPropertySet])
        if ($props.ContainsKey('System.Photo.DateTaken')) {
            $v = $props['System.Photo.DateTaken'].Value
            if ($v -is [DateTimeOffset]) { return $v.ToString('yyyy-MM-ddTHH:mm:ss') }
            if ($v -is [long] -or $v -is [UInt64]) { return [DateTime]::FromFileTime([long]$v).ToString('yyyy-MM-ddTHH:mm:ss') }
            return "$v"
        }
    } catch { }
    return $null
}

$engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages()

foreach ($line in Get-Content -LiteralPath $Jobs -Encoding UTF8) {
    if (-not $line.Trim()) { continue }
    $id, $src, $outJpg, $outJson = $line -split "`t"
    $result = [ordered]@{ id = $id; ok = $false; error = $null; width = 0; height = 0; date_taken = $null; text_angle = $null; lines = @() }
    $stream = $null
    try {
        $file = Wait-Op ([Windows.Storage.StorageFile]::GetFileFromPathAsync($src)) ([Windows.Storage.StorageFile])
        $stream = Wait-Op ($file.OpenAsync([Windows.Storage.FileAccessMode]::Read)) ([Windows.Storage.Streams.IRandomAccessStream])
        $dec = Wait-Op ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($stream)) ([Windows.Graphics.Imaging.BitmapDecoder])
        $result.date_taken = Get-DateTaken $dec

        $scale = [Math]::Min(1.0, $MaxSide / [double][Math]::Max($dec.OrientedPixelWidth, $dec.OrientedPixelHeight))
        $t = New-Object Windows.Graphics.Imaging.BitmapTransform
        $t.ScaledWidth = [uint32][Math]::Round($dec.PixelWidth * $scale)
        $t.ScaledHeight = [uint32][Math]::Round($dec.PixelHeight * $scale)
        $t.InterpolationMode = [Windows.Graphics.Imaging.BitmapInterpolationMode]::Fant
        $bmp = Wait-Op ($dec.GetSoftwareBitmapAsync(
            [Windows.Graphics.Imaging.BitmapPixelFormat]::Bgra8,
            [Windows.Graphics.Imaging.BitmapAlphaMode]::Premultiplied,
            $t,
            [Windows.Graphics.Imaging.ExifOrientationMode]::RespectExifOrientation,
            [Windows.Graphics.Imaging.ColorManagementMode]::DoNotColorManage)) ([Windows.Graphics.Imaging.SoftwareBitmap])
        $result.width = $bmp.PixelWidth
        $result.height = $bmp.PixelHeight

        if ($outJpg -and $outJpg -ne '-') {
            $dir = Split-Path -Parent $outJpg
            $folder = Wait-Op ([Windows.Storage.StorageFolder]::GetFolderFromPathAsync($dir)) ([Windows.Storage.StorageFolder])
            $dest = Wait-Op ($folder.CreateFileAsync((Split-Path -Leaf $outJpg), [Windows.Storage.CreationCollisionOption]::ReplaceExisting)) ([Windows.Storage.StorageFile])
            $ws = Wait-Op ($dest.OpenAsync([Windows.Storage.FileAccessMode]::ReadWrite)) ([Windows.Storage.Streams.IRandomAccessStream])
            $enc = Wait-Op ([Windows.Graphics.Imaging.BitmapEncoder]::CreateAsync([Windows.Graphics.Imaging.BitmapEncoder]::JpegEncoderId, $ws)) ([Windows.Graphics.Imaging.BitmapEncoder])
            $enc.SetSoftwareBitmap($bmp)
            Wait-Action ($enc.FlushAsync())
            $ws.Dispose()
        }

        $ocr = Wait-Op ($engine.RecognizeAsync($bmp)) ([Windows.Media.Ocr.OcrResult])
        $result.text_angle = $ocr.TextAngle
        $result.lines = @(foreach ($l in $ocr.Lines) {
            [ordered]@{
                text  = $l.Text
                words = @(foreach ($w in $l.Words) {
                    $r = $w.BoundingRect
                    [ordered]@{ t = $w.Text; x = [int]$r.X; y = [int]$r.Y; w = [int]$r.Width; h = [int]$r.Height }
                })
            }
        })
        $result.ok = $true
    } catch {
        $msg = $_.Exception.Message
        if ($_.Exception.HResult -eq -1072868846 -or $msg -match '0xC00D5212') {
            $msg = 'HEVC codec missing: install "HEVC Video Extensions" from the Microsoft Store (0xC00D5212)'
        }
        $result.error = $msg
    } finally {
        if ($stream) { $stream.Dispose() }
    }
    $json = $result | ConvertTo-Json -Depth 6 -Compress
    [System.IO.File]::WriteAllText($outJson, $json, (New-Object System.Text.UTF8Encoding($false)))
    "{0}`t{1}" -f $id, $(if ($result.ok) { 'ok' } else { 'error' })
}
