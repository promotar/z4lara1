# ⚡ Exhibitions v1.14.0 — Quick Start (5 Minutes)

## 🎯 Goal
Get photorealistic visitors running in your exhibitions **right now**.

---

## 📥 Step 1: Download & Install (2 minutes)

### For Production Users

```bash
# Download the ready-to-install package
wget https://releases.art-inpa.com/exhibitions-1.14.0.zip

# Or download via browser:
# https://releases.art-inpa.com/exhibitions-1.14.0.zip

# Then in Admin Dashboard:
# Plugins → Upload Module → exhibitions-1.14.0.zip → Install
```

**Wait 30 seconds for installation...**

✅ **Done!** Visitors now spawn automatically in all exhibitions.

---

## 🧪 Step 2: Test It (1 minute)

1. **Go to Virtual Art Gallery**: https://art-inpa.com/exhibitions/virtual

2. **Open any exhibition** (Aurora Grand Salon recommended)

3. **Look for 4 realistic visitors**:
   - Marcus (European male) - walking
   - Luna (Asian female) - inspecting art
   - Kwame (African male) - contemplating
   - Gabriela (Latina female) - gesturing

4. **Verify**:
   - ✓ Visitors walk smoothly
   - ✓ They stop at artworks
   - ✓ They look up/down at art
   - ✓ FPS > 30 (desktop) or > 20 (mobile)

---

## 🎨 Step 3: Customize (Optional, 2 minutes)

### Add Visitors to Your Own Exhibition

**In your exhibition's hall.json**:

```json
{
  "code": "my-gallery",
  "metadata": {
    "visitor_route": [
      {"x": -10, "z": 0},
      {"x": -5, "z": 0},
      {"x": 0, "z": 0},
      {"x": 5, "z": 0},
      {"x": 10, "z": 0},
      {"x": 10, "z": 10},
      {"x": 5, "z": 10},
      {"x": 0, "z": 10},
      {"x": -5, "z": 10},
      {"x": -10, "z": 10}
    ]
  }
}

```

**Result**: 2-6 visitors automatically spawn (depending on device)

### Adjust Visitor Behavior

**In Admin Panel** → Exhibitions Settings → (new) **Visitor Configuration**:

```
[ ] Enable Visitors
Visitor Count: [4] (2-6)
Quality: [Auto] (Low/Medium/High)
  
Behavior Weights:
  Walking: 25%
  Idle: 20%
  Sitting: 12%
  Inspecting: 20%
  Contemplating: 5%
  Gesturing: 3%

[Save]
```

---

## 🚀 That's It!

You now have **photorealistic visitors** in your exhibitions!

---

## 📊 What You Get

| Feature | Status |
|---------|--------|
| 4 unique avatars (Marcus, Luna, Kwame, Gabriela) | ✅ Included |
| Realistic walking animation | ✅ Included |
| Sitting on benches | ✅ Included |
| Inspecting artworks | ✅ Included |
| Head turning toward art | ✅ Included |
| Breathing & weight shifts | ✅ Included |
| Auto device scaling (2-6 visitors) | ✅ Included |
| Fallback to procedural figures | ✅ Included |
| Works in all exhibitions | ✅ Included |
| Configuration UI | ✅ Included |

---

## ❓ Common Questions

**Q: Will this slow down my site?**  
A: No. Visitors load asynchronously and auto-scale (2 on mobile, 6 on desktop).

**Q: Can I turn off visitors?**  
A: Yes. Admin → Exhibitions Settings → Disable Visitors toggle.

**Q: What if avatars fail to load?**  
A: Automatic fallback to procedural figures (instant load).

**Q: Do I need to change my exhibitions?**  
A: No. Visitors work automatically if you provide a `visitor_route`.

**Q: Can I customize the avatars?**  
A: Yes. Edit clothing colors, idle animations, walking speed in config.

**Q: Which browsers are supported?**  
A: Chrome, Firefox, Safari, Edge (all modern versions).

---

## 🎬 Visitor Behaviors

**They automatically:**
1. Walk the exhibition route
2. Stop and look at artworks
3. Rest on benches (if available)
4. Examine details closely
5. Gesture while standing
6. Breathe and shift weight naturally

**No programming required** — just provide the route!

---

## 📞 Need Help?

1. **Check status**: Press F12 → Console → type `Ve03UnifiedVisitors.getStats(viewer)`
2. **Reset**: Clear browser cache (Ctrl+Shift+Delete)
3. **Fallback**: Visitors will auto-load as procedural if avatars fail
4. **Report issue**: Check `README-UNIFIED-VISITORS.md` or admin panel

---

## 🎉 You're Ready!

**What to do next**:
- Create new exhibitions and add `visitor_route` to metadata
- Upload artworks (visitors will examine them!)
- Invite artists to showcase
- Share the link: "Walk through galleries with photorealistic visitors!"

---

**Version**: 1.14.0  
**Installation Time**: < 5 minutes  
**Setup Complexity**: Very easy  
**Production Ready**: Yes ✅

🎊 **Enjoy your new virtual visitors!**
