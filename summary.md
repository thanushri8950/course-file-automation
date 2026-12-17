# Project Requirement: Migrate Course File Automation from MySQL/phpMyAdmin to Supabase and Implement Complete DBMS Functionality

I am working on an existing **Course File Automation** web application. I want to migrate the entire database system from MySQL (currently managed through phpMyAdmin) to **Supabase (PostgreSQL)**.

I will provide the Supabase project URL and API key through secure configuration.

Your task is to thoroughly inspect the existing project, understand its current architecture, identify incomplete or missing database functionality, and implement the migration and required features.

**IMPORTANT: Do not simply connect Supabase and declare the migration complete. The actual application functionality must work correctly with persistent database operations.**

## 1. Complete MySQL to Supabase Migration

- Replace the existing MySQL database connection and queries with Supabase-compatible PostgreSQL operations.
- Configure the Supabase client correctly.
- Migrate the existing database schema, tables, relationships, constraints, indexes, and necessary data.
- Recreate the existing database structure in Supabase.
- Implement appropriate primary keys, foreign keys, unique constraints, and validation rules.
- Configure Row Level Security (RLS) policies wherever required.
- Ensure that faculty, admin, students, courses, uploaded files, and other existing application data are handled correctly.
- Remove dependencies on the old MySQL/phpMyAdmin connection once migration is verified.

Do not break the existing frontend, login system, dashboard, navigation, or other working functionality.

## 2. CRITICAL: Implement Proper File Upload and Database Storage

**This is one of the most important missing features in the current application.**

Currently, the application allows users to upload files, but the actual file storage and database integration are incomplete.

Implement a complete and reliable file-upload system.

Requirements:

- Whenever a faculty member uploads a file, the actual file must be permanently stored using Supabase.
- Use Supabase Storage for file contents and PostgreSQL for file metadata and relationships, unless there is a strong technical reason to use PostgreSQL binary storage directly.
- Store the original filename, file type, file size, upload date, faculty ID, course ID, category, and storage reference.
- Ensure every uploaded file is correctly associated with its respective faculty member and course.
- Implement file viewing, downloading, and deletion.
- Ensure files remain available after refreshing the page, logging out, logging in again, or restarting the application.
- Do not rely on temporary files, local folders, browser storage, or filesystem-only uploads.
- Display meaningful error messages if an upload or database operation fails.
- Prevent duplicate or incomplete records.
- Ensure database records and stored files remain consistent if an operation fails.

**Expected result:** When a faculty member uploads a PDF, Excel sheet, Word document, or other supported file, the file must actually be persisted in Supabase and retrievable later.

A success message must only appear after the storage operation and database record creation have succeeded.

## 3. Database Calculations and Download Functionality

The application must correctly perform the required calculations using database-backed data.

Requirements:

- Inspect all existing calculations and identify which ones are currently incomplete or incorrectly implemented.
- Implement the required calculations using appropriate PostgreSQL queries, database functions, views, or application-side logic where appropriate.
- Ensure calculations use actual stored database records rather than hardcoded or temporary values.
- Validate inputs and handle null values, missing records, duplicate entries, and invalid data.
- Prevent calculation errors and incorrect results.
- Ensure calculated results are correctly retrieved and displayed in the application.

### Download functionality

The results generated from these database calculations must be used for downloads.

- Generate downloadable Excel/PDF reports using the actual calculated results.
- Ensure the downloaded reports contain accurate and updated database information.
- Do not generate reports using dummy data or hardcoded values.
- Ensure the downloaded results match what is displayed in the application.

## 4. CRITICAL: Admin Faculty Management and Course Assignment

These two admin functionalities are essential and must be implemented properly.

### A. Adding Faculty

Whenever an admin adds a new faculty member:

- Create and persist the faculty record in Supabase.
- Store all required faculty information.
- Ensure faculty login credentials are handled securely using Supabase Auth.
- Associate the authentication user with the appropriate faculty profile.
- Prevent duplicate faculty accounts.
- Ensure newly added faculty members appear in the admin dashboard.
- Ensure the faculty member can log in using the created account.

Adding a faculty member must not be a frontend-only operation.

### B. Assigning Courses to Faculty

Whenever an admin assigns a course or subject to a faculty member:

- Store the assignment permanently in Supabase.
- Maintain proper relationships between faculty, courses, subjects, and academic years.
- Prevent invalid or duplicate assignments.
- Ensure assignments are reflected immediately in both the admin and faculty dashboards.
- Ensure faculty members can only access the courses assigned to them, subject to the application's access rules.
- Ensure assignments remain available after refreshing or logging in again.

**Expected result:** When an admin adds a faculty member or assigns a course, the information must be saved in Supabase and correctly reflected throughout the application.

## 5. Authentication, Security and Data Integrity

- Integrate authentication securely with Supabase Auth.
- Configure appropriate access permissions for admins, faculty, and students.
- Implement Row Level Security policies.
- Prevent unauthorized access to uploaded files and database records.
- Never expose secret API keys or service-role credentials in frontend JavaScript, public repositories, or client-side environment variables.
- Use environment variables and secure server-side configuration.
- Use the Supabase publishable/anon key only where appropriate.
- Validate all database operations and handle errors properly.

I will provide credentials separately through a secure configuration mechanism. Never hardcode them into source files.

## 6. Preserve Existing Application Functionality

Before making changes:

1. Inspect the entire existing repository.
2. Understand the existing frontend, backend, database schema, authentication, and application workflows.
3. Identify which features are already working.
4. Identify which database operations are incomplete or missing.
5. Identify all MySQL-specific queries and dependencies.
6. Prepare a migration plan before modifying the application.

Preserve the existing UI, design, navigation, dashboard layouts, and working features wherever possible.

Do not unnecessarily redesign the application.

Do not delete existing features or replace working functionality with dummy implementations.

## 7. Testing and Verification

Do not consider the migration complete simply because the application connects to Supabase.

Test the following workflows end to end:

1. Admin login.
2. Adding a new faculty member.
3. Verifying the faculty record in Supabase.
4. Assigning a course to a faculty member.
5. Verifying the assignment in Supabase.
6. Faculty login.
7. Faculty uploading different supported file types.
8. Verifying actual file persistence in Supabase Storage and metadata in PostgreSQL.
9. Viewing and downloading uploaded files.
10. Deleting files and verifying database/storage consistency.
11. Performing database calculations.
12. Verifying calculation results against expected values.
13. Downloading Excel/PDF reports generated from actual database results.
14. Refreshing the application and verifying that all data persists.
15. Testing access permissions for different user roles.

Fix any errors discovered during testing.

## 8. Implementation Rules

- Work with the existing repository rather than creating an unrelated new application.
- Inspect files before modifying them.
- Provide complete, working implementations rather than placeholder functions.
- Avoid unnecessary changes to unrelated frontend files.
- Do not leave old MySQL queries mixed with the new Supabase implementation.
- Do not claim a feature is implemented unless it has been tested.
- If a database migration is needed, provide executable SQL migration scripts.
- Maintain clean, readable, and modular code.
- Explain any required environment variables and configuration steps.
- Do not overwrite existing data without a backup.

## 9. Final Expected Deliverables

At the end, provide:

1. Fully migrated Supabase database.
2. Updated application database connection.
3. Complete file-upload and storage functionality.
4. Working database calculations.
5. Working Excel/PDF download functionality using calculated results.
6. Working admin faculty creation.
7. Working admin course assignment.
8. Correct authentication and access permissions.
9. SQL migration scripts.
10. Updated environment configuration example.
11. Testing results for all critical workflows.
12. List of modified files and explanation of changes.

### Final Priority

The three highest-priority requirements are:

**Priority 1:** All uploaded files must actually be stored in Supabase and retrievable without errors.

**Priority 2:** All required database calculations must work correctly, and their results must be used to generate downloads.

**Priority 3:** Admin operations for adding faculty and assigning courses must persist correctly in Supabase.

Please approach this as a complete database migration and functionality implementation, not merely an API integration task.

Start by auditing the existing repository and presenting the implementation plan. Then implement, test, and verify each feature systematically.