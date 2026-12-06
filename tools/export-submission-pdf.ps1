# Exports the submission .docx to .pdf through Word, repaginating before export.
# Usage:
#   powershell -File tools\export-submission-pdf.ps1
#   powershell -File tools\export-submission-pdf.ps1 -Docx storage\submission\Nizam-Submission-Mazen.docx

param(
    [string]$Docx = "storage\submission\Nizam-Submission-Mazen.docx",
    [string]$Pdf  = ""
)

$ErrorActionPreference = "Stop"

$docxPath = (Resolve-Path -LiteralPath $Docx).Path
if ([string]::IsNullOrWhiteSpace($Pdf)) {
    $Pdf = [System.IO.Path]::ChangeExtension($docxPath, ".pdf")
}
$pdfPath = [System.IO.Path]::GetFullPath($Pdf)

$word = $null
$doc = $null
try {
    $word = New-Object -ComObject Word.Application
    $word.Visible = $false
    $word.DisplayAlerts = 0

    # Open read-write so header/footer page numbers can resolve.
    $doc = $word.Documents.Open($docxPath, $false, $false)
    $doc.Fields.Update() | Out-Null

    # Force a full layout pass: without it Word can export a stale page count
    # and split a page that actually fits (or the reverse).
    $doc.Repaginate()
    $doc.Fields.Update() | Out-Null
    $doc.Repaginate()

    $pages = $doc.ComputeStatistics(2)    # 2 = wdStatisticPages
    $doc.SaveAs([ref]$pdfPath, [ref]17)   # 17 = wdExportFormatPDF

    Write-Host "PDF written: $pdfPath"
    Write-Host "Pages: $pages"
}
finally {
    if ($doc -ne $null) { $doc.Close(0) }
    if ($word -ne $null) { $word.Quit() }
    [System.Runtime.InteropServices.Marshal]::ReleaseComObject($word) | Out-Null
}
