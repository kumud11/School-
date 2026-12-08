# 🎓 LAN-based Learning Management System (LMS)

A complete PHP-based Learning Management System designed for LAN environments with teacher usage tracking and network monitoring dashboard.

## 📸 Screenshots

### Login
![Login screen](screenshots/01-login.png)

### Admin Dashboard
![Admin dashboard](screenshots/02-admin-dashboard.png)

### Manage Classes
![Manage classes](screenshots/03-admin-classes.png)

### Content Library
![Content library](screenshots/04-admin-content.png)

### Manage Users
![Manage users](screenshots/05-admin-users.png)

### LAN Monitoring
![LAN monitoring](screenshots/06-admin-lan.png)

### Teacher — Start Teaching Session
![Start teaching session](screenshots/07-teacher-dashboard.png)

### Teacher — Mark Attendance
![Mark attendance](screenshots/08-teacher-attendance.png)

## 🚀 Features

- **Authentication System**: Role-based login (Admin/Teacher) with session management
- **Admin Panel**: Manage classes, subjects, content, and teachers
- **Content Management**: Upload images, videos, PDFs, documents, and external links
- **Teacher Whiteboard**: HTML5 Canvas-based drawing board with save functionality
- **Usage Tracking**: Login/logout tracking, activity monitoring, page visits
- **LAN Monitoring**: Track IP addresses, websites accessed, and time spent
- **Analytics Dashboard**: Chart.js visualizations for subject usage, content types, and daily activity
- **PDF Reports**: Generate and download usage reports

## 📋 Requirements

- XAMPP (Apache + MySQL + PHP 7.4+)
- Modern web browser (Chrome, Firefox, Edge)
- Internet connection (for CDN assets: Bootstrap, Chart.js)

## 🛠️ Installation

### Step 1: Download/Extract
1. Download or clone this project
2. Copy the entire `lms` folder to your XAMPP htdocs directory:
   ```
   C:\xampp\htdocs\lms\
   ```

### Step 2: Create Database
1. Open XAMPP Control Panel
2. Start **Apache** and **MySQL**
3. Open phpMyAdmin: http://localhost/phpmyadmin
4. Click **Import** tab
5. Select the file: `lms/database/lms_database.sql`
6. Click **Go** to import

### Step 3: Configure Database
Edit `lms/config/database.php` if your database credentials differ from default:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'lms_db');
define('DB_USER', 'root');
define('DB_PASS', '');
```

### Step 4: Set Permissions
Ensure the uploads directory is writable:
```
lms/uploads/
lms/uploads/images/
lms/uploads/videos/
lms/uploads/pdfs/
lms/uploads/docs/
```

### Step 5: Run the Application
1. Open your browser
2. Navigate to: http://localhost/lms
3. Login with default credentials:
   - **Admin**: `admin@school.local` / `admin123`
   - **Teacher**: `teacher@school.local` / `teacher123`

## 📁 Project Structure

```
lms/
├── config/
│   ├── database.php          # Database connection & helpers
│   └── auth.php              # Authentication middleware
├── admin/
│   ├── index.php             # Admin panel router
│   ├── dashboard.php         # Analytics dashboard
│   ├── classes.php           # Class management
│   ├── subjects.php          # Subject management
│   ├── content.php           # Content upload & management
│   ├── users.php             # Teacher management
│   ├── reports.php           # Report generation
│   ├── lan.php               # LAN monitoring
│   ├── settings.php          # Admin settings
│   ├── get_subjects.php      # AJAX endpoint
│   └── export_report.php     # PDF report export
├── frontend/
│   ├── index.php             # Class selection
│   └── content.php           # Content display
├── whiteboard/
│   └── index.php             # Teacher whiteboard
├── assets/
│   ├── css/
│   │   └── style.css         # Custom styles
│   └── js/
│       └── main.js           # JavaScript utilities
├── uploads/
│   ├── images/
│   ├── videos/
│   ├── pdfs/
│   └── docs/
├── database/
│   └── lms_database.sql      # Database schema & sample data
├── login.php                 # Login page
├── logout.php                # Logout handler
└── index.php                 # Main entry point
```

## 👥 Default Users

| Role | Email | Password |
|------|-------|----------|
| Admin | admin@school.local | password |
| Teacher | teacher@school.local | password |

## 📊 Dashboard Features

### Admin Analytics
- Total active teachers
- Total usage hours
- Most accessed subjects
- Content usage count
- LAN usage statistics

### Charts
- **Bar Chart**: Subject usage statistics
- **Pie Chart**: Content type distribution
- **Line Chart**: Daily activity trends

## 🎨 Whiteboard Features

- Draw with mouse or touch (smart board compatible)
- Multiple colors and brush sizes
- Undo functionality
- Clear board
- Save as PNG image
- Session duration tracking

## 📈 LAN Monitoring

- Track IP addresses accessing content
- Monitor websites visited
- Time spent on each site
- Filter by IP or date
- Import simulated logs for testing
- Top websites and most active IPs statistics

## 🔐 Security Features

- Password hashing with bcrypt
- Session-based authentication
- SQL injection prevention (prepared statements)
- CSRF token protection
- Input sanitization
- File upload validation (type + size)
- Role-based access control
- Auto-logout after inactivity

## 🎯 Usage Tracking

### Teacher Activity
- Login/logout timestamps
- Session duration calculation
- Pages visited
- Content accessed
- Whiteboard usage

### LAN Usage
- IP address tracking
- Website monitoring
- Usage time per session
- Daily/weekly statistics

## 📄 PDF Reports

Generate reports with:
- Teacher activity summary
- Login/logout times
- Content usage statistics
- LAN usage reports
- Downloadable PDF format (browser print)

## 🔧 Troubleshooting

### Database Connection Error
- Ensure XAMPP MySQL is running
- Check database credentials in `config/database.php`

### Upload Not Working
- Check file permissions on `uploads/` directory
- Verify `upload_max_filesize` in `php.ini` (recommended: 100M)

### Charts Not Displaying
- Ensure internet connection for CDN assets
- Check browser console for errors

### Whiteboard Not Working
- Ensure browser supports HTML5 Canvas
- Try using Chrome or Firefox for best results

## 🌐 Browser Compatibility

- Chrome 90+
- Firefox 88+
- Edge 90+
- Safari 14+
- Supports touch devices and smart boards

## 📝 Notes

- All passwords are hashed using bcrypt
- Sessions expire after 8 hours of inactivity
- Files are validated for type and size before upload
- LAN logs can be imported for testing purposes
- Dashboard auto-refreshes every 30 seconds

## 🤝 Contributing

This is a complete standalone LMS system. Feel free to customize and extend it for your specific needs.

## 📄 License

This project is open source and available for educational use.
