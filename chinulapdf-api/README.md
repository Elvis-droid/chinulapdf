# ChinulaPDF — 100% Self-Hosted PDF Tools

No API keys. No iLovePDF. No third party. Everything runs on your own Render.com server.

---

## What's Included

| File | Purpose |
|---|---|
| `Dockerfile` | Builds the server with PHP 8.2 + Ghostscript + Imagick |
| `composer.json` | PHP libraries (FPDI, TCPDF, mPDF) |
| `router.php` | Routes requests for PHP built-in server |
| `public/index.php` | All API endpoints |
| `src/PdfProcessor.php` | Core PDF processing logic |
| `frontend/index.html` | The full website UI |
| `render.yaml` | Render.com deployment config |

## Tools Available

| Endpoint | Description |
|---|---|
| `POST /api/merge` | Merge multiple PDFs |
| `POST /api/split` | Split PDF into pages (ZIP) |
| `POST /api/compress` | Compress PDF size |
| `POST /api/rotate` | Rotate PDF pages |
| `POST /api/watermark` | Add text watermark |
| `POST /api/pagenumber` | Add page numbers |
| `POST /api/image-to-pdf` | Images → PDF |
| `POST /api/pdf-to-jpg` | PDF → JPG images (ZIP) |
| `POST /api/extract` | Extract page ranges |
| `POST /api/repair` | Repair corrupt PDF |
| `GET /api/test` | Diagnostics page |
| `GET /api/health` | JSON health check |

---

## Deploy to Render.com (Step by Step)

### Step 1 — Create a GitHub Repository

1. Go to **github.com** → sign in (or create free account)
2. Click **"New repository"**
3. Name it `chinulapdf`
4. Set to **Public** (required for Render free tier)
5. Click **"Create repository"**

### Step 2 — Upload project files

Option A — GitHub web interface (easiest):
1. Click **"uploading an existing file"**
2. Drag and drop ALL files from this ZIP maintaining folder structure:
   ```
   Dockerfile
   composer.json
   render.yaml
   router.php
   README.md
   public/
     index.php
   src/
     PdfProcessor.php
   frontend/
     index.html
   ```
3. Click **"Commit changes"**

Option B — Git command line:
```bash
git init
git add .
git commit -m "Initial ChinulaPDF"
git remote add origin https://github.com/YOURUSERNAME/chinulapdf.git
git push -u origin main
```

### Step 3 — Deploy on Render.com

1. Go to **render.com** → sign up free (use GitHub login)
2. Click **"New +"** → **"Web Service"**
3. Click **"Connect a repository"** → select `chinulapdf`
4. Render auto-detects your `Dockerfile` ✓
5. Settings:
   - **Name:** `chinulapdf`
   - **Region:** Oregon (US West) — free tier
   - **Branch:** `main`
   - **Plan:** `Free`
6. Click **"Create Web Service"**
7. Wait ~3-5 minutes for first build (Ghostscript install takes time)
8. Your site is live at: `https://chinulapdf.onrender.com`

### Step 4 — Verify

Visit:
```
https://chinulapdf.onrender.com/api/test
```

You should see:
```
=== ChinulaPDF Self-Hosted Diagnostics ===

Status                        : ONLINE ✓
PHP version                   : 8.2.x
FPDI (merge/split)            : loaded ✓
TCPDF (image→pdf)             : loaded ✓
Ghostscript                   : v10.x ✓
tmp/ writable                 : yes ✓
uploads/ writable             : yes ✓
```

---

## Important Notes for Render Free Tier

- **Spin-down:** Free services sleep after 15 minutes of inactivity. First request after sleep takes ~30 seconds to wake up. This is normal.
- **Storage:** Uploaded files are temporary (deleted on redeploy). This is fine — we delete them after processing anyway.
- **Custom domain:** You can add `chinulapdf.com` or any domain in Render dashboard → Settings → Custom Domains.

---

## Powered By

- [FPDI](https://www.setasign.com/products/fpdi/about/) — PDF import/merge/split
- [TCPDF](https://tcpdf.org/) — PDF creation, watermarks, page numbers
- [Ghostscript](https://www.ghostscript.com/) — PDF compression, PDF→image
- [Imagick](https://www.php.net/manual/en/book.imagick.php) — Image processing
- [Render.com](https://render.com) — Free hosting

**Zero API keys. Zero third-party services. 100% yours.**
