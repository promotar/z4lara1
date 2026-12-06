# 📦 Exhibitions v1.14.0 — Installation Guide

## 🚀 For End Users (Production Installation)

### Option 1: Automatic Installation (Recommended)

1. **Download the plugin package**:
   - `exhibitions-1.14.0.zip` (available from releases)
   - Should contain 4 photorealistic avatars pre-integrated

2. **Install via Admin Dashboard**:
   ```
   Login to: https://art-inpa.com/admin
   → Plugins & Extensions
   → Upload Module
   → Select exhibitions-1.14.0.zip
   → Click "Install"
   ```

3. **Verify Installation**:
   - Go to: Virtual Art Gallery
   - Open any exhibition (Aurora Grand Salon recommended)
   - Should see 4 realistic visitors walking around
   - No console errors

### Option 2: Manual Installation

1. **Extract to modules folder**:
   ```bash
   unzip exhibitions-1.14.0.zip -d /path/to/modules/exhibitions
   ```

2. **Clear cache**:
   ```bash
   php artisan cache:clear
   php artisan view:clear
   php artisan optimize:clear
   ```

3. **Register module** (if not auto-discovered):
   ```bash
   php artisan module:enable exhibitions
   ```

4. **Publish assets**:
   ```bash
   php artisan module:publish exhibitions
   ```

---

## 👨‍💻 For Developers (Building from Source)

### Prerequisites

```bash
# Node.js 18+ required
node --version  # Should be v18+

# npm 9+ required
npm --version   # Should be v9+

# PHP 8.2+ for Laravel
php --version   # Should be PHP 8.2+
```

### Build Process

#### Step 1: Setup Development Environment

```bash
cd D:\mod-current\exhibitions

# Install dependencies
npm install --no-audit --no-fund

# (Optional) Approve scripts if prompted
npm approve-scripts --allow-scripts-pending
```

#### Step 2: Download Avatar Models

```powershell
# PowerShell (Windows)
powershell -ExecutionPolicy Bypass -File scripts/download-avatars.ps1

# Or manually:
# 1. Visit: https://mint.gg/free-3d-models/realistic-young-man
# 2. Download GLB, rename to "marcus.glb"
# 3. Place in: resources/private-assets/avatars/marcus.glb
# 4. Repeat for luna, kwame, gabriela
```

**Expected files**:
```
resources/private-assets/avatars/
├── marcus.glb       (1.6 MB)
├── luna.glb         (1.3 MB)
├── kwame.glb        (1.5 MB)
├── gabriela.glb     (1.4 MB)
└── LICENSE.txt      (CC0 license)
```

#### Step 3: Build the Bundle

```bash
npm run build -- --config vite.ve03-public.config.js

# Output:
# resources/private-assets/js/ve03-public-viewer.bundle.js (~3.9 MB)
```

#### Step 4: Test Locally

```bash
# Start local test harness
cd D:\mod-inspect\ve03-hall50\harness
node server.mjs

# In browser:
# http://localhost:8099

# Verify:
# ✓ 4 realistic visitors visible
# ✓ Smooth animations
# ✓ No console errors
# ✓ FPS > 30
```

#### Step 5: Package for Distribution

```bash
cd D:\mod-current\exhibitions

# Clean node_modules (not needed in distribution)
rm -r node_modules

# Create zip package
# Windows Explorer → exhibitions folder → Send to → Compressed (zipped) folder
# Or use PowerShell:
zip -r exhibitions-1.14.0.zip . \
  -x "node_modules/*" \
  ".git/*" \
  "*.bak" \
  "*.log"

# Result: exhibitions-1.14.0.zip (~12-15 MB)
```

#### Step 6: Deploy to Production

```bash
# Option A: Via Admin Dashboard
# 1. Login to production
# 2. Plugins → Upload Module
# 3. Select exhibitions-1.14.0.zip
# 4. Install

# Option B: Direct Upload
scp exhibitions-1.14.0.zip root@art-inpa.com:/tmp/
# Then on production server:
# unzip /tmp/exhibitions-1.14.0.zip -d /path/to/modules/exhibitions
# php artisan cache:clear
# php artisan optimize

# Option C: Git Push
cd W:\مشاريع\z4lara1-core-2026-11-17
git add modules/exhibitions
git commit -m "feat(exhibitions): v1.14.0 unified photorealistic visitors"
git push origin main
# Then pull on production server
```

---

## 🔧 Configuration After Install

### Global Configuration

Edit `config/exhibitions.php` or use admin UI:

```php
// config/exhibitions.php
return [
    'visitors' => [
        'enabled' => true,
        'quality' => 'auto', // 'low', 'medium', 'high', 'auto'
        'max_count' => 6,    // 2-6 visitors per exhibition
    ],
    
    'avatars' => [
        'preload' => true,
        'timeout' => 15000, // ms
        'fallback_to_procedural' => true,
    ],
];
```

### Per-Exhibition Configuration

In exhibition metadata (`exhibitions_virtual_environments.metadata_report`):

```json
{
  "visitor_route": [
    {"x": -5, "z": 0},
    {"x": 0, "z": 0},
    {"x": 5, "z": 0}
  ],
  "visitor_config": {
    "enabled": true,
    "count": 4,
    "behaviors": {
      "sitting": {"weight": 0.1},
      "gesturing": {"weight": 0.1}
    }
  }
}
```

---

## 🧪 Testing

### Unit Tests

```bash
php artisan test modules/exhibitions

# Or specific test:
php artisan test modules/exhibitions --filter VisitorTest
```

### Integration Tests

```bash
# Test avatar loading
php artisan tinker
> \Modules\Exhibition\Tests\AvatarLibraryTest::testLoadAll()

# Test visitor spawning
> \Modules\Exhibition\Tests\VisitorSystemTest::testAutoSpawn()
```

### Performance Testing

```javascript
// In browser console while viewing exhibition:
Ve03UnifiedVisitors.getStats(viewer)

// Output example:
{
  count: 4,
  quality: 'medium',
  memory: 60, // MB
  fps: 55,
  drawCalls: 120
}
```

---

## 🆘 Troubleshooting

### Avatars Not Downloading

**Problem**: Script fails to download avatars

**Solution**:
```powershell
# Check internet connection
ping mint.gg

# Try fallback sources
# Download manually from:
# - https://mint.gg/free-3d-models/realistic-young-man
# - https://vuena.itch.io/blocky-characters-free-sample

# Place in correct folder:
# D:\mod-current\exhibitions\resources\private-assets\avatars\
```

### Build Fails

**Problem**: `npm run build` returns errors

**Solution**:
```bash
# Clear cache
rm -r node_modules package-lock.json

# Reinstall
npm install --no-audit --no-fund

# Rebuild with verbose output
npm run build -- --config vite.ve03-public.config.js --debug
```

### Visitors Not Appearing

**Problem**: "Failed to load avatars" in console

**Solution**:
1. Check avatars are in correct folder: `resources/private-assets/avatars/`
2. Check file permissions: `chmod 644 *.glb`
3. Check server headers allow CORS
4. Try fallback: Set `fallback_to_procedural: true`

### Performance Issues

**Problem**: Low FPS when visitors appear

**Solution**:
```php
// In exhibitions config:
'visitors' => [
    'max_count' => 2,  // Reduce count
    'quality' => 'low', // Reduce quality
    'preload' => false, // Disable preload
],
```

---

## 📋 Installation Checklist

### Pre-Installation
- [ ] Backup current exhibitions module
- [ ] Ensure Node.js 18+ installed
- [ ] Ensure PHP 8.2+ installed
- [ ] Check disk space (> 500 MB free)

### Installation
- [ ] Download avatars (if not included)
- [ ] Run `npm install`
- [ ] Run `npm run build`
- [ ] Test locally at `http://localhost:8099`
- [ ] Verify 4 visitors appear and animate
- [ ] Package as `exhibitions-1.14.0.zip`
- [ ] Upload to production

### Post-Installation
- [ ] Verify module is active in admin
- [ ] Check exhibitions load without errors
- [ ] Test all existing exhibitions
- [ ] Test new exhibition creation
- [ ] Monitor performance (FPS, memory)
- [ ] Check database migrations ran
- [ ] Review changelog for breaking changes

### Rollback Plan (if needed)
- [ ] Keep backup of previous version
- [ ] Restore: `unzip exhibitions-1.13.0.zip -d modules/exhibitions`
- [ ] Clear cache: `php artisan cache:clear`
- [ ] Test: Verify exhibitions work

---

## 📞 Support

If installation fails:

1. **Check logs**:
   ```bash
   tail -f storage/logs/laravel.log
   cat storage/logs/exhibitions.log
   ```

2. **Check console** (browser DevTools):
   - Open exhibition
   - Press F12
   - Check Console tab for errors

3. **Check deployment**:
   - Verify all 4 avatar GLBs are present
   - Verify bundle was built correctly
   - Verify CORS headers on avatar endpoints

4. **Reset to working state**:
   ```bash
   php artisan module:disable exhibitions
   php artisan cache:clear
   php artisan module:enable exhibitions
   ```

---

## ✅ Verification Checklist

After installation, verify:

- [ ] Admin panel loads without errors
- [ ] "Virtual Art Gallery" menu item appears
- [ ] Aurora Grand Salon loads
- [ ] 4 realistic visitors visible walking
- [ ] Visitors stop and inspect artworks
- [ ] No console JavaScript errors
- [ ] FPS stays > 30 on desktop
- [ ] Mobile version shows 2 visitors (on mobile)
- [ ] Can create new exhibitions
- [ ] New exhibitions auto-spawn visitors (if route provided)
- [ ] All existing artworks still visible
- [ ] Artist dashboard still functional

---

## 🎉 Installation Complete!

Your exhibitions now have **photorealistic visitors** in all exhibitions with realistic animations.

**Next Steps**:
1. Create a new exhibition with a `visitor_route`
2. Upload artworks
3. Invite artists
4. Watch visitors explore your gallery!

---

**Version**: 1.14.0  
**Date**: December 4, 2026  
**Status**: 🟢 Production Ready

For updates and issues, check: `README-UNIFIED-VISITORS.md` and `CHANGELOG.md`
