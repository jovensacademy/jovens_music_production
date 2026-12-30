# Jovens Academy – Music Production Enquiry & Course Application System

## 1. Local Setup & Database
1. Ensure MySQL/MariaDB is running and import `database/schema.sql` into `music_production_ja`:
   ```bash
   mysql -u root music_production_ja < database/schema.sql
   ```
2. Copy `.env.example` to `.env` and configure your database, admin credentials, and Google Sheets values.
3. Start PHP's built-in server from the project root:
   ```bash
   php -S localhost:8000
   ```

## 2. Admin Login
- **URL:** `/admin/login.php`
- **Default Local Credentials (in `.env`):**
  - Username: `admin`
  - Password: `JovensAdmin@2026`
- To generate a new password hash for production:
  ```bash
  php -r "echo password_hash('YourStrongPassword', PASSWORD_BCRYPT);"
  ```

## 3. Google Sheets Integration (Apps Script Web App)
1. Create two Google Sheets:
   - **Sheet 1:** `Music Production Masterclass Enquiries`
   - **Sheet 2:** `Music Production Course Applications`
2. Open **Extensions → Apps Script** in a Google Sheet, paste the script below, and deploy as a **Web App** (Execute as: *Me*, Who has access: *Anyone*):
   ```javascript
   function doPost(e) {
     var data = JSON.parse(e.postData.contents);
     if (data.secret !== 'YOUR_SECRET_HERE') {
       return ContentService.createTextOutput(JSON.stringify({ success: false, error: 'Unauthorized' }))
         .setMimeType(ContentService.MimeType.JSON);
     }
     var ss = SpreadsheetApp.openById(data.sheet_id);
     var sheet = ss.getSheets()[0];
     var headers = Object.keys(data.row);
     if (sheet.getLastRow() === 0) {
       sheet.appendRow(headers);
     }
     var values = headers.map(function (h) { return data.row[h]; });
     sheet.appendRow(values);
     return ContentService.createTextOutput(JSON.stringify({ success: true }))
       .setMimeType(ContentService.MimeType.JSON);
   }
   ```
3. Set `GOOGLE_SHEETS_MASTERCLASS_ID`, `GOOGLE_SHEETS_COURSE_ID`, `GOOGLE_APPS_SCRIPT_URL`, and `GOOGLE_APPS_SCRIPT_SECRET` in `.env`.
4. Failed syncs are logged in `google_sheet_sync_logs` and can be retried from `/admin/settings.php`.
