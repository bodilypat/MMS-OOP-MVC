medical-management-system/
│
├── frontend/
│   ├── index.html
│   ├── login.html
│   ├── dashboard.html
│   │
│   ├── pages/
│   │   ├── patients.html
│   │   ├── doctors.html
│   │   ├── appointments.html
│   │   ├── medical-records.html
│   │   ├── prescriptions.html
│   │   ├── pharmacy.html
│   │   ├── inventory.htmls
│   │   ├── laboratory.html
│   │   ├── billing.html
│   │   ├── reports.html
│   │   └── users.html
│   │
│   ├── css/
│   │   ├── style.css
│   │   ├── veriables.css
│   │   ├── layout.css
│   │   ├── components.css 
│   │   ├── dashboard.css
│   │   ├── form.css
│   │   ├── table.css
│   │   ├── responsive.css
│   │   │
│   │   └── modules/
│   │       ├── patints.css 
│   │       ├── doctors.css 
│   │       ├── appointments.css
│   │       ├── medical-records.css
│   │       ├── prescriptions.css
│   │       ├── pharmacy.css
│   │       ├── inventory.css
│   │       ├── laboratory.css 
│   │       ├── billing.css 
│   │       └── reports.css
│   │
│   ├── js/
│   │   ├── app.js
│   │   ├── api.js
│   │   ├── auth.js
│   │   ├── config.js
│   │   ├── utils.js
│   │   │
│   │   ├── components/
│   │   │   ├── header.js 
│   │   │   ├── sidebar.js 
│   │   │   ├── modal.js 
│   │   │   ├── notification.js 
│   │   │   └── pagination.js
│   │   │
│   │   └── modules/
│   │       ├── patints.js  
│   │       ├── doctors.js  
│   │       ├── appointments.js 
│   │       ├── medical-records.js 
│   │       ├── prescriptions.js 
│   │       ├── pharmacy.js 
│   │       ├── inventory.js 
│   │       ├── laboratory.js  
│   │       ├── billing.js 
│   │       └── reports.js 
│   │
│   └── assets/
│       ├── images/
│       ├── icons/
│       └── fonts/
│
├── backend/
│   ├── index.php
│   │
│   ├── config/
│   │   ├── database.php
│   │   ├── config.php
│   │   └── constants.php
│   │
│   ├── routes/
│   │   ├── api.php
│   │   ├── auth.php
│   │   ├── patients.php
│   │   ├── doctors.php
│   │   ├── appointment.php 
│   │   ├── medical-records.php 
│   │   ├── prescriptions.php 
│   │   ├── pharmacy.php 
│   │   ├── inventory.php 
│   │   ├── billing.php 
│   │   └── reports.php
│   │
│   ├── api/
│   │   ├── auth/
│   │   │   ├── login.php
│   │   │   ├── register.php
│   │   │   ├── me.php
│   │   │   ├── logout.php
│   │   │   ├── change-password.php
│   │   │   └── forgot-password.php
│   │   │
│   │   ├── dashboard/
│   │   │   ├── summary.php 
│   │   │   ├── statistics.php 
│   │   │   └── activities.php
│   │   │
│   │   ├── patients/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   ├── delete.php
│   │   │   └── search.php
│   │   │
│   │   ├── doctors/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   ├── delete.php 
│   │   │   └── availability.php
│   │   │
│   │   ├── appointments/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   ├── cancel.php
│   │   │   └── calendar.php
│   │   │
│   │   ├── medical-records/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   └── update.php
│   │   │
│   │   ├── prescriptions/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   └── cancel.php
│   │   │
│   │   ├── pharmacy/
│   │   │   ├── list.php
│   │   │   ├── dispense.php
│   │   │   └── history.php
│   │   │
│   │   ├── inventory/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   ├── stock-in.php
│   │   │   ├── stock-out.php
│   │   │   └── movements.php
│   │   │
│   │   ├── laboratory/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── update.php
│   │   │   └── results.php
│   │   │
│   │   ├── billing/
│   │   │   ├── invoices.php
│   │   │   ├── create-invoice.php
│   │   │   ├── get.php
│   │   │   ├── payments.php
│   │   │   └── summary.php
│   │   │
│   │   └── reports/
│   │       ├── patients.php
│   │       ├── appointments.php
│   │       ├── revenue.php
│   │       └── inventory.php
│   │
│   ├── controllers/
│   │   ├── AuthController.php
│   │   ├── PatientController.php
│   │   ├── DoctorController.php
│   │   ├── AppointmentController.php
│   │   ├── MedicalRecordController.php
│   │   ├── PrescriptionController.php
│   │   ├── PharmacyController.php
│   │   ├── InventoryController.php
│   │   ├── LaboratoryController.php
│   │   ├── BillingController.php
│   │   └── ReportController.php
│   │
│   ├── services/
│   │   ├── AuthService.php
│   │   ├── DashboardService.php
│   │   ├── PatientService.php
│   │   ├── DoctorService.php
│   │   ├── AppointmentService.php
│   │   ├── MedicalRecordService.php
│   │   ├── PrescriptionService.php
│   │   ├── PharmacyService.php 
│   │   ├── NotificationService.php
│   │   └── ReportService.php 
│   │
│   ├── models/
│   │   ├── User.php
│   │   ├── Patient.php
│   │   ├── Doctor.php
│   │   ├── Appointment.php
│   │   ├── MedicalRecord.php
│   │   ├── Prescription.php
│   │   ├── Pharmacy.php
│   │   ├── Inventory.php
│   │   ├── LabTest.php
│   │   ├── Invoice.php
│   │   ├── Payment.php 
│   │   ├── Report.php 
│   │   └── AuditLog.php
│   │
│   ├── middleware/
│   │   ├── auth.php
│   │   ├── authorization.php
│   │   ├── csrf.php
│   │   ├── rate-limit.php
│   │   └── request-validation.php 
│   │
│   ├── validators/
│   │   ├── PatientValidator.php
│   │   ├── DoctorValidator.php
│   │   ├── AppointmentValidator.php
│   │   └── UserValidation.php 
│   │
│   ├── helpers/
│   │   ├── response.php
│   │   ├── valiation.php
│   │   ├── security.php
│   │   ├── logger.php 
│   │   ├── paginations.php 
│   │   └── sanitizer.php
│   │
│   ├── exceptions/
│   │   ├── ApiException.php 
│   │   ├── ValidationsException.php
│   │   └── NotFoundException.php
│   │
│   └── storages/
│       └── logs/
│
├── database/
│   ├── schema.sql
│   ├── seed.sql
│   ├── migrations/
│   └── backups/
│
├── test/
│   ├── api/
│   ├── integration/
│   └── manual-QA/
│
├── docs/
│   ├── schema.sql
│   ├── seed.sql
│   ├── migrations/
│   └── backups/
│
├── .env.example 
├── .gitignore
├── composer.json
└── README.md

┌───────────────────────────────┐
│           FRONTEND            │
│                               │
│ HTML → JavaScript → api.js    │
└───────────────┬───────────────┘
                │ HTTP/JSON
                ▼
┌───────────────────────────────┐
│          PHP REST API         │
│                               │
│ CORS → Auth → Role → API      │
└───────────────┬───────────────┘
                ▼
┌───────────────────────────────┐
│         Controllers           │
│                               │
│ Business/application logic    │
└───────────────┬───────────────┘
                ▼
┌───────────────────────────────┐
│            Models             │
│                               │
│ Database operations / PDO     │
└───────────────┬───────────────┘
                ▼
┌───────────────────────────────┐
│            MySQL              │
│                               │
│ Patients, Doctors, Billing,   │
│ Pharmacy, Laboratory, etc.    │
└───────────────────────────────┘

Authentication flow 

             Login Form
                  │
                  ▼
          POST /auth/login.php
                  │
                  ▼
             Validate input
                  │
                  ▼
           Find user in MySQL
                  │
                  ▼
        password_verify()
                  │
          ┌───────┴────────┐
          │                │
       Invalid            Valid
          │                │
        401                ▼
                   Regenerate Session ID
                           │
                           ▼
                    Create PHP Session
                           │
                           ▼
                     Return JSON
