VELORA CAR RENTAL - FILE STRUCTURE

Copy all four files into:
C:\xampp\htdocs\CarRental\

Files:
- index.html : website pages and layout
- style.css  : all design and responsive styling
- app.js     : frontend behavior and API requests
- api.php    : PHP backend, sessions, database queries and reports

Open:
http://localhost/CarRental/

API health check:
http://localhost/CarRental/api.php?action=health

Database:
- MySQL database name: car_rental
- Default XAMPP MySQL user: root
- Password in api.php is currently blank. Change $dbPassword if your MySQL root account uses a password.

Keep the database schema and existing data. Do not re-import the DDL if it contains DROP DATABASE.
