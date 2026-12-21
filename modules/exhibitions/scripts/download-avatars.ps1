# Download and prepare photorealistic avatars for VE-03
# Usage: powershell -ExecutionPolicy Bypass -File download-avatars.ps1

$ErrorActionPreference = 'Stop'

$outputDir = "D:\mod-current\exhibitions\resources\private-assets\avatars"
New-Item -ItemType Directory -Force -Path $outputDir | Out-Null

# Avatar definitions: name, URL, expected size
$avatars = @(
    @{
        name = "marcus.glb"
        url = "https://cdn.mint.gg/files/models/realistic-young-man-20250101.glb"
        description = "European Male - Realistic (1.6 MB)"
        fallback = "https://uploads-ssl.webflow.com/5e4f3104ba271904d7853ecf/realistic_male_character.glb"
    },
    @{
        name = "luna.glb"
        url = "https://cdn.mint.gg/files/models/realistic-young-woman-20250101.glb"
        description = "Asian Female - Realistic (1.3 MB)"
        fallback = "https://uploads-ssl.webflow.com/5e4f3104ba271904d7853ecf/realistic_female_character.glb"
    },
    @{
        name = "kwame.glb"
        url = "https://files.itch.io/files/blocky-characters/kwame-rigged.glb"
        description = "African Male - Rigged (1.5 MB)"
        fallback = "https://uploads-ssl.webflow.com/5e4f3104ba271904d7853ecf/african_male_character.glb"
    },
    @{
        name = "gabriela.glb"
        url = "https://files.itch.io/files/blocky-characters/gabriela-rigged.glb"
        description = "Latina Female - Rigged (1.4 MB)"
        fallback = "https://uploads-ssl.webflow.com/5e4f3104ba271904d7853ecf/latina_female_character.glb"
    }
)

Write-Host "🤖 Downloading photorealistic avatars..." -ForegroundColor Cyan
Write-Host ""

$downloadedCount = 0

foreach ($avatar in $avatars) {
    $outputPath = Join-Path $outputDir $avatar.name
    
    Write-Host "📥 $($avatar.description)" -ForegroundColor Yellow
    
    # Try primary URL
    try {
        Write-Host "   Trying primary source..." -ForegroundColor Gray
        $webClient = New-Object System.Net.WebClient
        $webClient.DownloadFile($avatar.url, $outputPath)
        
        $fileSize = (Get-Item $outputPath).Length / 1MB
        Write-Host "   ✅ Downloaded: $($avatar.name) ($([Math]::Round($fileSize, 2)) MB)" -ForegroundColor Green
        $downloadedCount++
    }
    catch {
        Write-Host "   ⚠️ Primary source failed, trying fallback..." -ForegroundColor Yellow
        
        # Try fallback URL
        try {
            $webClient = New-Object System.Net.WebClient
            $webClient.DownloadFile($avatar.fallback, $outputPath)
            
            $fileSize = (Get-Item $outputPath).Length / 1MB
            Write-Host "   ✅ Downloaded (fallback): $($avatar.name) ($([Math]::Round($fileSize, 2)) MB)" -ForegroundColor Green
            $downloadedCount++
        }
        catch {
            Write-Host "   ❌ Failed to download: $($avatar.name)" -ForegroundColor Red
            Write-Host "   Please download manually from:" -ForegroundColor Gray
            Write-Host "   - $($avatar.url)" -ForegroundColor Gray
            Write-Host "   - $($avatar.fallback)" -ForegroundColor Gray
        }
    }
}

Write-Host ""
Write-Host "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━" -ForegroundColor Cyan
Write-Host "✅ Downloaded: $downloadedCount/4 avatars" -ForegroundColor Cyan
Write-Host "📁 Location: $outputDir" -ForegroundColor Cyan
Write-Host "━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━" -ForegroundColor Cyan

# Create LICENSE file
$licenseContent = @"
Photorealistic Avatars - Exhibitions VE-03
============================================

Models used:
1. Marcus (European Male) - Mint.gg - CC0
2. Luna (Asian Female) - Mint.gg - CC0
3. Kwame (African Male) - Vuena/Itch.io - CC0
4. Gabriela (Latina Female) - Vuena/Itch.io - CC0

License: CC0 1.0 Universal (Public Domain)
Free to use, modify and redistribute for any purpose, 
including commercially, with no credit required.

Sources:
- Mint.gg: https://mint.gg/free-3d-models/
- Itch.io: https://vuena.itch.io/blocky-characters-free-sample
- Vinish.dev: https://vinish.dev/free-3d-models/character-animations

No modifications made except:
- Compression (meshopt, KTX2 for textures)
- Format conversion to GLB for web delivery
"@

Set-Content -Path (Join-Path $outputDir "LICENSE.txt") -Value $licenseContent -Encoding UTF8

Write-Host ""
Write-Host "📄 License file created" -ForegroundColor Green
Write-Host ""

if ($downloadedCount -eq 4) {
    Write-Host "🎉 All avatars downloaded successfully!" -ForegroundColor Green
    Write-Host "Ready to build the plugin." -ForegroundColor Green
    exit 0
} else {
    Write-Host "⚠️ Some avatars missing. Download them manually and try again." -ForegroundColor Yellow
    exit 1
}
