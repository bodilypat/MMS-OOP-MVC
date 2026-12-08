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
│   │   ├── patients/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   └── delete.php
│   │   │
│   │   ├── doctors/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   └── delete.php
│   │   │
│   │   ├── appointments/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   ├── cancel.php
│   │   │   └── delete.php
│   │   │
│   │   ├── medical-records/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   └── delete.php
│   │   │
│   │   ├── prescriptions/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   └── delete.php
│   │   │
│   │   ├── pharmacy/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   └── delete.php
│   │   │
│   │   ├── inventory/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   ├── delete.php
│   │   │   └── stock.php
│   │   │
│   │   ├── laboratory/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   └── delete.php
│   │   │
│   │   ├── billing/
│   │   │   ├── create.php
│   │   │   ├── list.php
│   │   │   ├── get.php
│   │   │   ├── update.php
│   │   │   ├── delete.php
│   │   │   └── payment.php
│   │   │
│   │   └── reports/
│   │       ├── dashboard.php
│   │       ├── patients.php
│   │       ├── appointments.php
│   │       ├── billing.php
│   │       ├── pharmacy.php
│   │       ├── inventory.php
│   │       └── laboratory.php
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
