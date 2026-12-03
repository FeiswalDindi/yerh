# YERH Schools · Real IOMAD 5.1 Multi-Tenant Guide (Local + Contabo VPS)

Primary and high schools in YERH use a dedicated **real IOMAD 5.1 (Moodle 5.1)** multi-tenant instance (`schools.feiso.me` on Contabo VPS, and `localhost:8090` / `*.localhost:8090` locally on Windows), completely separate from the main YERH Moodle (`learn.feiso.me`).

- **YERH Admin Dashboard** handles school applications, outbound school email invitations, signed MOU PDF storage, Principal/Headteacher details, IOMAD provisioning, and school activation/suspension.
- **Real IOMAD / Moodle** handles the full Moodle experience for every school: branded per-school login page (`local_yerhschools`), full Moodle Boost UI styled in YERH navy & gold, IOMAD Company Admin Dashboard, Departments (grades/forms/streams), Department Managers (HODs), Teachers, Students (Admission Number + Parent Phone Number login), 4-column Student CSV import, holiday homework assignments with PDF annotation, auto-graded quizzes, gradebooks, and the Moodle Mobile App.

---

## 1. Local Offline Testing (Real IOMAD 5.1 on Windows)

Your Windows machine runs **real IOMAD 5.1** on PHP 8.4 + portable **MariaDB 10.11.20** (port `3308`) with zero impact on XAMPP or `yerh_db`:

### Start Local Real IOMAD (works 100% offline)
```powershell
./scripts/start-local-real-iomad.ps1
```
- Starts portable MariaDB 10.11 on `127.0.0.1:3308` (if not already running).
- Syncs `deploy/iomad/local/yerhschools/` + YERH brand assets into `.runtime/iomad/public/local/yerhschools/`.
- Serves **real IOMAD / Moodle 5.1** at `http://localhost:8090` and automatic school subdomains at `http://<school>.localhost:8090`.

### Switch Your Local YERH Between Local Real IOMAD & Contabo VPS Real IOMAD
```powershell
# Point local YERH to your offline local real IOMAD (http://localhost:8090)
./scripts/switch-iomad-target.ps1 -Target local

# Point local YERH to your live Contabo VPS real IOMAD (http://schools.feiso.me)
./scripts/switch-iomad-target.ps1 -Target vps
```
Saved credentials & tokens live in `.runtime/iomad-targets.json` (gitignored).

---

## 2. Contabo VPS (`schools.feiso.me`)

Real IOMAD 5.1 is installed in `/var/www/iomad` (`public/` webroot), database `yerh_iomad`, data dir `/var/iomaddata`, with wildcard Nginx vhost `/etc/nginx/sites-available/schools.feiso.me.conf` (`schools.feiso.me` + `*.schools.feiso.me`) and 1-minute cron `/etc/cron.d/yerh-iomad`. Existing `/var/www/moodle` (`learn.feiso.me`) and `/var/www/yerh` remain completely untouched.

### Enable Public Access & Wildcard HTTPS on `schools.feiso.me`
1. In your `feiso.me` DNS panel, add two A-records pointing to `77.216.145.104`:
   - `schools.feiso.me` → `77.216.145.104`
   - `*.schools.feiso.me` → `77.216.145.104`
2. Issue a Let's Encrypt wildcard TLS certificate on the VPS:
   ```bash
   certbot certonly --manual --preferred-challenges dns \
     -d schools.feiso.me -d '*.schools.feiso.me'
   ```
   Attach the cert to `/etc/nginx/sites-available/schools.feiso.me.conf`, reload Nginx, and switch `IOMAD_SCHEME=https` in `.env` (dynamic `config.php` automatically serves `https://` once TLS is enabled).

### Sync Local Plugin / Theme Edits to Contabo VPS
```bash
bash /var/www/yerh/deploy/iomad/install-iomad-vps.sh --sync
```
