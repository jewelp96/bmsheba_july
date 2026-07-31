School Management System

A modular, web-based School Management System developed with PHP and MySQL for managing academic results, attendance, admissions, finance, communication, teachers, students, and administrative operations.

The project is designed for real school workflows and supports separate databases for different modules. It runs locally with XAMPP and can be deployed on cPanel shared hosting.

Overview

This application provides a centralized platform for school administration while keeping major services modular.

Main modules include:

Result Management

Attendance Management

Admission Management

Finance and Accounts

SMS and Communication

Teacher Management

Student Management

Authentication and User Profiles

Administrative Dashboard

Main Features

Result Management

Exam creation and configuration

Subject setup by class and group

Class teacher and subject teacher assignment

Written, MCQ, and practical marks entry

Automatic total calculation

Absent entry using A

Subject-wise pass-mark validation

Combined Bangla and English paper calculation

Optional or fourth-subject setup

Optional-subject bonus calculation

Group-wise subject filtering

Class-specific ICT mark-entry rules

Individual and bulk marks entry

Section-wise result deadlines

Global marks-entry locking

Result analysis and fail-list generation

Marksheet and Reports

Professional printable marksheets

GPA, grade point, letter grade, total marks, and position

Separate Class 6–8 and Class 9–10 result rules

Optional-subject bonus display

Absent-subject failure handling

Class teacher, guardian, and headmaster signatures

Multi-page marksheet printing

Tabulation sheets

Group-wise tabulation

Merit lists

Combined-section merit ranking

Pass and fail reports

A4 print-friendly layouts

Teacher Dashboard

Separate teacher dashboard

Class teacher marks-entry panel

Subject teacher marks-entry panel

Class-, section-, and group-based permissions

Lead-section merit-list permissions

Server-side authorization

Responsive mobile marks-entry tables

Profile management

Login ID and password change

Forgot-password support

Administrator Dashboard

Teacher creation and management

Teacher assignment management

Exam, subject, and grading setup

Optional-subject setup

Result-control panel

Global and section-wise mark locking

Teacher notice management

Activity logs

Full merit-list access

SMS gateway configuration

Test SMS sending

Notice System

Add, edit, activate, deactivate, and delete notices

Scrolling notice bar on teacher dashboards

Notice start and expiry dates

Notice priority

Responsive display

Authentication and Password Recovery

Secure login

Role-based access

Teacher profile

Login ID update

Password update

Forgot-password workflow

Email or mobile reset

Time-limited OTP

Registered mobile validation

SMS-based OTP delivery

SMS Gateway

Automas SMS API integration

API URL, API key, and sender ID configuration

Encrypted API-key storage

Single and bulk SMS

ASCII and Unicode messages

Long-message detection

SMS response logs

Status-code handling

Password-reset OTP delivery

Administrator test panel

Technology Stack

Backend

PHP

PDO

MySQL / MariaDB

Session-based authentication

Prepared statements

cURL

OpenSSL

Frontend

HTML5

CSS3

Bootstrap

JavaScript

jQuery

AJAX

Font Awesome

Responsive CSS

Print-specific CSS

Development and Deployment

XAMPP

Apache

phpMyAdmin

cPanel

Shared Linux hosting

Git

GitHub

Architecture

The project uses a modular, multi-database architecture.

school_result_db  -> Exams, subjects, marks, grades, assignments
attendance        -> Students, attendance, classes, sections
sms_sender        -> SMS-related data
finance           -> Finance and payment data
admission         -> Admission data

Database names may include a cPanel prefix in production.

Local:
school_result_db
attendance

cPanel:
cpanelprefix_school_result_db
cpanelprefix_attendance

Database connections are managed through a central configuration file.

Important Academic Rules

ICT Marks Entry

Class 6–8 ICT:
Written (combined MCQ + Written)
Practical
Total

Class 9–10 ICT:
MCQ
Practical
Total

Other Subjects:
Written
MCQ
Practical
Total

Optional Subjects

Science:
Higher Mathematics or Biology

Commerce:
Agriculture Studies

Arts / Humanities:
Agriculture Studies

Merit-List Permissions

Administrator:
Can view every class and section.

Class Teacher:
Can view the assigned class and authorized section scope.

Lead Teachers:
SC-A1 -> Authorized Science sections
B.S-A -> Authorized Commerce sections
Hum-A -> Authorized Arts/Humanities sections
Class 8 Section A -> Authorized Class 8 sections

Subject Teacher:
Cannot access a class merit list unless also assigned as a class teacher.

Simplified Project Structure

project-root/
├── result_system/
│   ├── admin_dashboard.php
│   ├── teacher_dashboard.php
│   ├── login.php
│   ├── profile.php
│   ├── forgot_password.php
│   ├── reset_password.php
│   ├── db_config.php
│   ├── mark_entry.php
│   ├── mark_entry_class_teacher.php
│   ├── mark_entry_subject.php
│   ├── view_marksheet_print.php
│   ├── view_marksheet_print_junior.php
│   ├── view_marksheet_print_senior.php
│   ├── print_tabulation_ct.php
│   ├── class_merit_list.php
│   ├── print_merit_list_ct.php
│   ├── result_analysis.php
│   ├── result_control.php
│   ├── set_optional_subject.php
│   ├── manage_notices.php
│   ├── teacher_notice_bar.php
│   ├── sms_gateway.php
│   ├── sms_gateway_helper.php
│   └── password_reset_sender.php
├── database/
│   └── SQL files
└── README.md

The actual structure may vary depending on module separation and deployment.

Installation

Requirements

PHP 7.4 or later

MySQL or MariaDB

Apache or a compatible web server

PDO MySQL extension

cURL extension

OpenSSL extension

mbstring extension

A modern web browser

Local Setup with XAMPP

Clone or download the repository.

git clone https://github.com/your-username/your-repository.git

Copy the project to:

C:\xampp\htdocs\your-project\

Start Apache and MySQL.

Open phpMyAdmin:

http://localhost/phpmyadmin

Create the required databases.

Import the corresponding SQL files.

Configure db_config.php.

$db_host = '127.0.0.1';
$db_port = '3306';
$db_user = 'root';
$db_pass = '';

$db_result_name = 'school_result_db';
$db_att_name = 'attendance';

Open the application:

http://localhost/your-project/result_system/

cPanel Deployment

Upload the project to the required domain or subdomain folder.

public_html/your-project/result_system/

Create databases in:

cPanel -> MySQL Databases

Create and assign a database user.

Import SQL files with phpMyAdmin.

Configure production credentials in db_config.php.

Confirm all cPanel database prefixes.

Enable:

PDO MySQL

cURL

OpenSSL

mbstring

Select a compatible PHP version.

Test login, dashboards, marks entry, printing, and SMS delivery.

SMS Gateway Configuration

The administrator can configure the SMS gateway from:

result_system/sms_gateway.php

Required information:

API URL
API Key
Approved Sender ID

Current Automas API endpoint:

https://api.automas.com.bd/

The API key is encrypted before being saved.

When changing to another SMS provider, sms_gateway_helper.php may require an update if the new provider uses different request parameters or response formats.

Security

Implemented protections include:

Prepared SQL statements

PDO exception handling

Session-based authentication

Role-based access control

Server-side class and section validation

Teacher-assignment validation

CSRF protection for sensitive forms

Encrypted SMS API-key storage

Masked mobile numbers in SMS logs

Restricted merit-list access

Global and section-wise marks-entry locks

HTML output escaping

Production error logging

Never Commit

Database passwords
Real API keys
Sender credentials
sms_gateway_secret.php
Email passwords
Production database backups
Student personal data

Recommended .gitignore:

.env
db_config.php
sms_gateway_secret.php
*.log
error_log
/database/backups/
uploads/private/

Replace all production credentials with sample values before making the repository public.

Responsive Design

The application is optimized for:

Desktop

Laptop

Tablet

Mobile

A4 print

Marks-entry tables use controlled horizontal scrolling on small screens so multi-digit marks remain visible.

Testing Checklist

Administrator login

Teacher login

Class teacher assignment

Subject teacher assignment

Marks entry and editing

Mobile-responsive marks entry

Automatic total calculation

Absent entry

Optional-subject setup

Marksheet generation

Tabulation generation

Merit-list permissions

Fail-list generation

Result locking

Teacher notices

Profile and password update

Forgot-password OTP

SMS gateway response

cPanel database connection

A4 print output

Screenshots

Create a screenshots folder:

screenshots/
├── admin-dashboard.png
├── teacher-dashboard.png
├── marks-entry.png
├── marksheet.png
├── tabulation-sheet.png
├── merit-list.png
└── sms-gateway.png

Example:

![Admin Dashboard](screenshots/admin-dashboard.png)

Future Improvements

Parent portal

Student portal

Mobile application

Automated attendance SMS

Online admission

Payment gateway

Advanced finance reports

Cloud backup

REST API

Email notifications

Advanced analytics

PDF and Excel export

Multi-school support

Automatic class promotion

Contribution

This project is currently maintained as a school-specific management solution.

For collaboration:

Create a feature branch.

Make focused changes.

Test locally and on staging.

Submit a pull request.

Never include production credentials or student data.

Author

Developed and maintained by BM Web Development Team.

Areas of development:

PHP application development

MySQL database design

School result automation

Role-based authorization

Responsive dashboards

SMS API integration

cPanel deployment and debugging

License

No open-source license has been added yet.

Unless a separate license file is included, this source code should be treated as proprietary and may not be copied, redistributed, or used commercially without permission.

Disclaimer

This project contains school-specific business rules. Before using it for another institution, review:

Grading policies

Subject combinations

Pass marks

Optional-subject rules

GPA calculation

Class and section structure

SMS provider settings

Data-protection requirements

Always test with sample data before production deployment.
