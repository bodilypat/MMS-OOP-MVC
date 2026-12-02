/**
 *  MEDICAL MANAGEMENT SYSTEM 
 *  Communication Fetch API integration dashboard 
 *  Fetch API integration dashboard 
 **/
(() => {
    "use strict";

    const API = window.API;
    const App = window.App;

    const CONFIG = Object.freeze({
        appointmentLimit: 5,
        activityLimit: 5,

        /* Set a positive interval only if automatic refresh needed. */  
        refreshIntervalMs: 0,

        endpoints: Object.freeze({
            me: "auth/me.php",
            patients: "appointments/list.php",
            doctors: "doctors/list.php",
            billingSummary: "billing/summary.php",
            prescriptions: "prescriptions/list.php",
            inventory: "inventory/list.php",
            pharmacySummary: "pharmacy/summary.php",

            /* Optional endpoints. */
            summary: "dashboard/summary.php",
            alerts: "dashboard/alerts.php",
            activity: "dashboard/activity.php"
        })
    });

    /* Validate required global dependencies. */
    if (!API) {
        throw new Error("API Client is not initialized. Check api.js loading order.");
    }

    if (!App) {
        throw new Error("App is not initialized. Check app.js loading order.");
    }

    const state = {
        loading: false,
        initialized: false,
        requestVersion: 0,
        user: null,
        lastUpdated: null,
    };

    const elements = {};
    const byId = (id) => document.getElementById(id);
    function cacheElements() {
        [
            "connectionStatus",
            "currentUserName",
            "currentUserRole",
            "welcomeUserName",
            "dashboardDate",
            "refreshDate",
            "logoutButton", 
            "dashboardPageStatus",
            "summaryUpdateAt",
            "totalPatients",
            "activeDoctors",
            "outstandingBalance",
            "pendingLabResults",
            "pendingPrescriptions",
            "lowStoryItems",
            "overdueInvoice",
            "appointmentsCount",
            "alertsStatus",
            "dashboardAlert",
            "activityStatus",
            "recentActivity",
            "footerYear"
        ].forEach((id) => {
            elements[id] = byId(id);
        });
    }

    function setText(id, value) {
        const element = elements[id] || byId(id);

        if (element) {
            element.textContent = value == null ? "" : String(value);
        }
    }
    
    function showStatus(element, message, type = "info") {
        if (!element) {
            return;
        }

        element.textContent = message;
        element.hidden = false;
        element.classList.remove(
            "dashboard-error",
            "dashboard-loading",
            "dashboard-empty"
        );

        if (type === "error") {
            element.classList.add("dashboard-error");
        } else if (type === "loading") {
            element.classList.add("dashboard-loading");
        } else if (type === "empty") {
            element.classList.add("dashboard-empty");
        }
    }

    function hideStatus(element) {
        if (!element) {
            return;
        }

        element.textContent = "";
        element.hidden = true;
    }

    function setPageMessage(message, type="info") {
        const element = elements.dashboardPageStatus;
        if (!element) {
            return;
        }

        if (!message) {
            element.textContent = "";
            element.hidden = true;
            element.classList.remove("alert-error", "alert-success");
            return;
        }

        element.textContent = message;
        element.hidden = false;
        element.classList.remove("alert-error", "alert-success");

        if (type === "error") {
            element.classList.add("alert-error");
        } else if (type === "success") {
            element.classList.add("alert-success");
        }
    }

    function setConnectionStatus(connected, message) {
        const element = elements.connectionStatus;
        if (!element) {
            return;
        }

        element.textContent = message;
        element.classList.remove(
            "badge-success",
            "badge-danger",
            "badge-neutral",
            "badge-warning"
        );
        
        element.classList.add(connected ? "badge-success" : "badge-warning");
    }

    function formatInteger(value) {
        const number = Number(value);
        if (!Number.isFinite(number)) return "-";

        return new Intl.NumberFormat(undefined, {
            maximumFractionDigits: 0
        }).format(number);
    }

    function formatCurrency(value) {
        const number = Number(value);
        if (!Number.isFinite(number)) return "-"

        return new Intl.NumberFormat(undefined, {
            style: "currency",
            currency: "USD"
        }).format(number);
    }

    function formatDate(value) {
        if (!value) return "-";

        const date = new Date(value);
        if (Number.isNaN(date.getTime())) {
            return String(value);
        }

        return new Intl.DateTimeFormat(undefined, {
            year: "numeric",
            month: "short",
            day: "numeric"
        }).format(date);
    }

    function formatTime(value) {
        if (!value) return "-";
    
        /* A SQL TIME value */
        const timeMatch = String(value).match(/^(\d{2}):(\d{2})(?::\d{2})?$/);

        if (timeMatch) {
            const date =  new Date();
            date.setHours(Number(timeMatch[1]), Number(timeMatch[2]), 0, 0);

            return new Intl.DateTimeFormat(undefined, {
                hour: "numeric",
                minute: "2-digit"
            }).format(date);
        }

        const date = new Date(value);
        if(Number.isNaN(date.getTime())) {
            return String(value);
        }

        return new Intl.DateTimeFormat(undefined, {
            hour: "numeric",
            minute: "2-digit"
        }).format(date);
    }

    function localDateString(date = new Date()) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, "0");
        const day = String(date.getDate()).padStart(2, "0");

        return `${year}-${month}-${day}`;
    }

    function normalizeResponse(response) {
        /* shared API clients commonly return either the JSON envelope */
        if (response == null ) return {};

        if (typeof response === "object" && Object.prototype.hasOwnProperty.call(response, "success")) {
            if (response.success === false) {
                throw new Error(response.message || "The server could not complete the request.");
            }

            return response.data ?? {};
        }

        return response;
    }

    function getArray(response, keys = []) {
        const data = normalizeResponse(response);
        if (Array.isArray(data)) return data;

        if (!data || typeof data !== "object") return [];
        for (const key of keys) {
            if (Array.isArray(data[key])) return data[key];
        }

        if (data.data && Array.isArray(data.data)) {
            return data.data;
        }

        if (data.items && Array.isArray(data.items)) {
            return data.items;
        }

        if (data.results && Array.isArray(data.results)) {
            return data.results;
        }

        return [];
    }

    function getObject(response) {
        const data = normalizeResponse(response);
        return data && typeof data === "object" && !Array.isArray(data)
            ? data 
            : {};
    }

    function getTotal(response, arrayKeys = []) {
        const data = getObject(response);

        const candidates = [
            data.total,
            data.total_count,
            data.totalCount,
            data.pagination?.total,
            data.meta?.total,
            data.meta?.total_count,
            data.count
        ];

        for(const value of candidates) {
            if (value !== undefined && value !== null && value !== "" && Number.isFinite(Number(value))) {
                return Number(value);
            }
        }

        return getArray(response, arrayKeys).length;
    }

    function getFirstDefined(object, keys, fallback = null) {
        if (!object || typeof object !== "object") return fallback;
        for (const key of keys) {
            const value = object[key];

            if (value !== undefined && value !== null && value !== "") {
                return value;
            }
        }

        return fallback;
    }

    function getPatientName(record) {
        const directName = getFirstDefined(record, [
            "patient_name",
            "full_name",
            "patient",
            "name"
        ]);

        if (typeof directName === "string") return directName;
        const firstName = getFirstDefined(record, [
            "first_name",
            "firstName"
        ], "");

        const lastName = getFirstDefined(record, [
            "last_name",
            "lastName"
        ], "");

        return `${firstName} ${lastName}`.trim() || "Patient";
    }

    function getDirectorName(record) {
        const directName= getFirstDefined(record, [
            "doctor_name",
            "provider_name",
            "doctor",
            "provider"
        ]);
        if (typeof directName === "string") return directName;

        const firstName = getFirstDefined(record, [
            "doctor_first_name",
            "first_name"
        ], "");

        const lastName = getFirstDefined(record, [
            "doctor_last_name",
            "last_name"
        ], "");

        return `${firstName} ${lastName}`.trim() || "-";
    }

    function appendCell(row, value, className = ""){
        const cell = document.createElement("td");

        /* Never use innerHTML for API-provided vales. */
        cell.textContent =  value == null ? "-" : String(value);
        if (className) {
            cell.className =className;
        }

        row.appendChild(cell);
        return cell;
    }

    function setMetric(id, value, formatter = formatInteger) {
        setText(id, value == null ? "-" : formatter(value));
    }

    async function request(endpoint, params = {}) {
        if (!API || typeof API.get !== "function") {
            throw new Error("The shared API client is not available.");
        }

        return API.get(endpoint, params);
    }

    async function optionalRequest(endpoint, params = {}) {
        try {
            return await request(endpoint, params);
        } catch (error) {
            /* Optional feeds must never be represented as successful */
            return {
                __dashboardUnavailable: true,
                __error: error 
            };
        }
    }

    function isUnavailable(response) {
        return Boolean(response && response.__dashboardUnavailable);
    }

    function startLoadingState() {
        setPageMessage("");
        
        showStatus(
            elements.appointmentsStatus,
            "loading appointments...",
            "loading"
        );

        showStatus(
            elements.alertsStatus,
            "Loading operational alerts...",
            "loading"
        );

        showStatus(
            elements.activityStatus,
            "Loading recent activity...",
            "loading"
        );

        setConnectionStatus(false, "Loading data");
    }

    function clearChildren(element) {
        if (!element) return;
        
        while (element.firstChild) {
            element.removeChild(element.firstChild);
        }
    }

    function renderAppointments(response) {
        const body = elements.appointmentsTableBody;
        if (!body) return;

        clearChildren(body);
        if (isUnavailable(response)) {
            showStatus(
                elements.appointmentsStatus,
                "Appointment data is temporarily unavailable.", "error"
            );
            setText("appointmentsCount", 'Appointment data unavailable');
            return;
        }

        const appointments = getArray(response, [
            "appointment",
            "items",
            "results",
        ]);

        if (appointments.length === 0) {
            showStatus(
                elements.appointmentsStatus,
                "No appointments were returned for today.",
                "empty"
            );

            setText("appointmentsCount", " 0 appointments returned");
            return;
        }

        hideStatus(elements.appointmentsStatus);
        const fragment = document.createDocumentFragment();
        appointments.slice(0, CONFIG.appointmentLimit).forEach((appointment) => {
            const row = document.createElement("tr");
            const appointmentTime = getFirstDefined(appointment, [
                "appointment_time",
                "start_time",
                "scheduled_at",
                "appointment_date"
            ]);

            let displayTime = "-";
            if(appointmentTime) {
                const datePart = String(appointmentTime).slice(0, 10);
                displayTime = datePart === localDateString()
                    ? formatTime(String(appointmentTime).slice(11) || appointmentTime)
                    : formatTime(appointmentTime);
            }

            appendCell(row, displayTime);
            appendCell(row, getPatientName(appointment));
            appendCell(row, getDoctorName(appointment));

            const statusCell = document.createElement("td");
            const statusText = String(getFirstDefined(appointment, ["status"], "Unknown"));

            const badge = document.createElement("span");
            badge.className = "badge badge-neutral";
            badge.textContent = statusText;

            const normalizedStatus = statusText.toLowerCase();
            if (["completed", "confirmed"].includes(normalizedStatus)) {
                badge.className = "badge badge-success";
            } else if (["cancelled", "canceled", "no_show", "no-show"].includes(normalizedStatus)) {
                badge.className = "badge badge-danger";
            } else if (["pending", "scheduled", "in_process"].includes(normalizedStatus)) {
                badge.className = "badge badge-warning";
            }

            statusCell.appendChild(badge);
            row.appendChild(statusCell);

            fragment.appendChild(row);
        });
        
        body.appendChild(fragment);
        const total = getTotal(response, [
            "appointments",
            "items",
            "results"
        ]);

        setText(
            "appointmentsCount",
            `${formatInteger(total)} appointment${total === 1 ? "" : "s"} returned` 
        );
    }

    function renderUnavailableMetric(id, response) {
        if (isUnavailable(response)) {
            setText(id, "Unavailable");
        }
    }

    function renderAlerts(response) {
        const list = elements.dashboardAlerts;
        if (!list) return;

        clearChildren(list);
        if (isUnavailable(response)) {
            showStatus(
                elements.alertsStatus,
                "Alert are unavailable. Check your access and API configuration", 
                "error"
            );
            return;
        }

        const alerts = getArray(response, ["alerts", "items", "results"]);
        if (alerts.length === 0) {
            showStatus(
                elements.alertsStatus,
                "No alert records were returned.",
                "empty"
            );
            return;
        }

        hideStatus(elements.alertsStatus);
        const fragment = document.createDocumentFragment();

        alerts.forEach((alert) => {
            const item = document.createElement("li");
            item.className = "dashboard-alert";

            const heading = document.createElement("strong");
            heading.textContent = String(
                getFirstDefined(alert, ["title", "type", "category"], "Alert")
            );

            const description = document.createElement("p");
            description.textContent = String(
                getFirstDefined(
                    alert,
                    ["message", "description", "summary"],
                    "Review this item in the relevant module."
                )
            );

            item.appendChild(heading);
            item.appendChild(description);
            
            const severity = getFirstDefined(
                alert,
                ["severity", "priority", "status"],
                null
            );

            if (severity) {
                const meta = document.createElement("small");
                meta.textContent = String(severity);
                item.appendChild(meta);
            }
        });

        list.appendChild(fragment);
    }

    function renderActivity(response) {
        const list = elements.recentActivity;
        if (!list) return;

        clearChildren(list);
        if (isUnavailable(response))  {
            showStatus(
                elements.activityStatus,
                "Recent activity is unavailable.",
                "error"
            );
            return;
        }

        const activities = getArray(response, [
            "activities",
            "activity",
            "items",
            "results"
        ]);

        if (activities.length === 0) {
            showStatus(
                elements.activityStatus,
                "No activity records were returned.",
                "empty"
            );
            return;
        }

        hideStatus(elements.activityStatus);
        const fragment = document.createDocumentFragment();

        activities.slice(0, CONFIG.activityLimit).forEach((activity) => {
            const item = document.createElement("li");
            item.textContent = "dashboard-activity-item";

            const title = document.createElement("strong");
            title.textContent = String(
                getFirstDefined(
                    activity,
                    ["description", "action", "title", "event"],
                    "System activity"
                )
            );

            const details = document.createElement("small");
            const timestamp = getFirstDefined(
                activity,
                ["created_at", "timestamp", "occurred_at"],
                null
            );

            details.textContent = timestamp ? formatDate(timestamp) : "Date unavailable";

            item.appendChild(title);
            item.appendChild(details);
            fragment.appendChild(item);
        });

        list.appendChild(fragment);
    }

    function applySummary(response) {
        if (isUnavailable(response)) return false;

        const metrics = {
            totalPatients: [
                ["total_patients", "patient_total", "patients"],
                formatInteger
            ],
            todayAppointments: [
                ["today_appointments", "appointments_today"],
                formatInteger
            ],
            activeDoctors: [
                ["active_doctors", "doctors_active"],
                formatInteger
            ],
            outstandingBalance: [
                ["outstanding_balance", "total_outstanding"],
                formatCurrency 
            ],
            pendingLabResults: [
                ["pending_lab_result", "pending_results"],
                formatInteger 
            ],
            pendingPrescriptions: [
                ["pending_prescriptions", "prescriptions_pending"],
                formatInteger
            ],
            lowStockItems: [
                ["low_stock_items", "low_stock_count"],
                formatInteger
            ],
            overdueInvoices: [
                ["overdue_invoices", "overdue_invoice_count"],
                formatInteger
            ]
        };

        let foundAtLeastOne = false;
        Object.entries(metrics).forEach(([elementId, definition]) => {
            const [keys, formatter] = definition;
            const value = getFirstDefined(summary, keys, null);

            if (value !== null) {
                setMetric(elementId, value, formatter);
                foundAtLeastOne = true;
            }
        });

        return foundAtLeastOne;
    }

    function updateUserDisplay(user) {
        if (!user || typeof user !== "object") return;
        state.user = user;

        const firstName = getFirstDefined(user, [
            "first_name",
            "firstName"
        ], "");

        const lastName = getFirstDefined(user, [
            "last_name",
            "lastName"
        ], "");

        const name = getFirstDefined(user, [
            "name",
            "full_name",
            "fullName",
            "username"
        ], `${firstName} ${lastName}`.trim() || "User");

        const roleValue = getFirstDefined(user, [
            "role_name",
            "role",
            "user_role"
        ], "Authorized user");

        /* Display only. Server-side authorization remains mandatory. */
        setText("currentUserName", name);
        setText("welcomeUserName", name);
        setText("currentUserRole", roleValue);

        const avatar = document.querySelector(".user-avatar");
        if (avatar) {
            avatar.textContent = String(name).trim().charAt(0).toUpperCase() || "U";
        }
    }

    async function loadUser() {
        try {
            const response = await request(CONFIG.endpoints.me);
            const userData = getObject(response);

            const user= userData.user || userData;

            if (user && typeof user=== "object") {
                updateUserDisplay(user);
            }
        } catch (error) {
            setText("currentUserName", "Authenticated user");
            setText("welcomeUserName", "User");
            setText("currentUserRole", "Role unavailable");
        }
    }

    async function loadDashboard() {
        if (state.loading) return;

        state.loading = true;
        const version = ++state.requestVersion;

        if (elements.refreshDashboard){
            elements.refreshDashboard.disabled = true;
            elements.refreshDashboard.setAttribute("aria-busy", "true");
        }

        startLoadingState();
        const today = localDateString();

        try {
            /* Optional aggregate endpoints */
            const results = await Promise.allSettled([
                optionalRequest(CONFIG.endpoints.summary),
                optionalRequest(CONFIG.endpoints.patients, {
                    page: 1,
                    limit: 1
                }),
                optionalRequest(CONFIG.endpoints.appointments, {
                    date_form: today,
                    date_to: today,
                    page: 1,
                    limit: CONFIG.appointmentLimit
                }),
                optionalRequest(CONFIG.endpoints.doctors, {
                    page: 1,
                    limit: 1,
                    status: "active"
                }),
                optionalRequest(CONFIG.endpoints.billingSummary),
                optionalRequest(CONFIG.endpoints.prescriptions, {
                    page: 1,
                    limit: 1,
                    status: "pending"
                }),
                optionalRequest(CONFIG.endpoints.laboratory, {
                    page: 1,
                    limit: 1,
                    status: "pending"
                }),
                optionalRequest(CONFIG.endpoints.inventory, {
                    page:1,
                    limit: 1,
                    stock_status: "low"
                }),
                optionalRequest(CONFIG.endpoints.pharmacySummary),
                optionalRequest(CONFIG.endpoints.alerts),
                optionalRequest(CONFIG.endpoints.activity, {
                    page: 1,
                    limit: CONFIG.activityLimit
                })
            ]);
            
            if (version !== state.requestVersion) return;

            const[ 
                summaryResult,
                patientsResult,
                appointmentsResult,
                doctorsResult,
                billingResult,
                prescriptionsResult,
                laboratoryResult,
                inventoryResult,
                pharmacyResult,
                alertsResult,
                activityResult
            ] = results.map((result) => {
                if (result.status === "fulfilled") {
                    return result.value;
                }

                return {
                    __dashboardUnavailable: true,
                    __error: result.reason
                };
            });

            let hasSuccessfulFeed = false;

            /* Prefer a backend aggregate endpoint. */
            if (applySummary(summaryResult)) {
                hasSuccessfulFeed = true;
            }

            /* Patient count. */
            if (!isUnavailable(patientsResult)) {
                const patientTotal = getTotal(patientsResult, [
                    "patients",
                    "items",
                    "results"
                ]);

                setMetric("totalPatients", patientTotal);
                hasSuccessfulFeed = true;
            } else {
                renderUnavailableMetric("totalPatients", patientsResult);
            }

            /* Appointments. */
            if (!isUnavailable(appointmentsResult)) {
                const appointmentTotal = getTotal(appointmentsResult, [
                    "appointments",
                    "items",
                    "results"
                ]);

                setMetric("todayAppointments", appointmentTotal);
                renderAppointments(appointmentsResult);
                hasSuccessfulFeed = true;
            } else {
                renderAppointments(appointmentsResult);
                renderUnavailableMetric("totalAppointment", appointmentsResult);
            }

            /* Doctors. */
            if (!isUnavailable(doctorsResult)) {
                const doctorTotal = getTotal(doctorsResult, [
                    "doctors",
                    "items",
                    "results"
                ]);

                setMetric("activeDoctors", doctorTotal);
                hasSuccessfulFeed = true;
            } else {
                renderUnavailableMetric("activeDoctors", doctorsResult);
            }

            /* Billing summary. */
            if (!isUnavailable(billingResult)) {
                const billing = getObject(billingResult);
                const outstanding = getFirstDefined(billing, [
                    "outstanding_balance",
                    "outstandingBalance",
                    "total_outstanding",
                    "outstanding"
                ]);

                const overdue = getFirstDefined(billing, [
                    "overdue_invoices",
                    "overdueInvoices",
                    "overdue_invoice_count"
                ]);

                if (outstanding !== null) {
                    setMetric("outstandingBalance", outstanding, formatCurrency);
                }

                if (overdue !== null) {
                    setMetric("overdueInvoice", overdue);
                }

                hasSuccessfulFeed = true;
            } else {
                renderUnavailableMetric("outstandingBalance", billingResult);
                renderUnavailableMetric("overdueInvoices", billingResult);
            }

            /* Pending prescriptions. */
            if (!isUnavailable(prescriptionsResult)) {
                setMetric(
                    "pendingPrescriptions",
                    getTotal(prescriptionsResult, [
                        "prescriptions",
                        "items",
                        "results"
                    ])
                );
                hasSuccessfulFeed = true;
            } else {
                renderUnavailableMetric("pendingPrescriptions", prescriptionsResult);
            }

            /* Laboratory. */
            if (!isUnavailable(laboratoryResult)) {
                setMetric(
                    "pendingLabResults",
                    getTotal(laboratoryResult, [
                        "results",
                        "laboratory",
                        "orders",
                        "items"
                    ])
                );

                hasSuccessfulFeed = true;
            } else {
                renderUnavailableMetric("pendingLabResults", laboratoryResult);
            }

            /* Inventory. */
            if (!isUnavailable(inventoryResult)) {
                setMetric(
                    "lowStockItems",
                    getTotal(inventoryResult, [
                        "inventory",
                        "items",
                        "results",
                        "products"
                    ])
                );

                hasSuccessfulFeed = true;
            } else {
                renderUnavailableMetric("lowStockItems", inventoryResult);
            }

            /* Pharmacy summary. */
            if (!isUnavailable(pharmacyResult)) {
                const pharmacy = getObject(pharmacyResult);

                const lowStock = getFirstDefined(pharmacyResult, [
                    "low_stock_items",
                    "low_stock_count"
                ]);

                if (lowStock !== null) {
                    setMetric("lowStockItems", lowStock);
                }

                hasSuccessfulFeed = true;
            }

            renderAlerts(alertsResult);
            renderActivity(activityResult);

            if (!isUnavailable(alertsResult) || !isUnavailable(activityResult)) {
                hasSuccessfulFeed = true;
            }

            state.lastUpdated =  new Date();

            setText(
                "summaryUpdatedAt",
                `Updated ${new Intl.DateTimeFormat(undefined, {
                    hour: "numeric",
                    minute: "2-digit"
                }).format(state.lastUpdated)}`
            );

            setConnectionStatus(
                hasSuccessfulFeed,
                hasSuccessfulFeed ? "Data loaded" : "Data unavailable"
            );

            if (!hasSuccessfulFeed) {
                setPageMessage(
                    "Dashboard data could not be loaded. Verify your PHP API endpoints, authentication, and database connection.",
                    "error"
                );
            } else {
                setPageMessage("");
            }
        } catch (error) {
            if (version !== state.requestVersion) return;

            setConnectionStatus(false, "Connection error");

            setPageMessage(
                "Unable to load dashboard data. Please try refreshing the page.",
                "error"
            );

            showStatus(
                elements.appointmentsStatus,
                "Unable to load appointments.",
                "error"
            );

            showStatus(
                elements.alertsStatus,
                "Unable to load alerts.",
                "error"
            );

            showStatus(
                elements.activityStatus,
                "Unable to load recent activity.",
                "error"
            );
        } finally {
            if (version === state.requestVersion) {
                status.loading = false;

                if (elements.refreshDashboard) {
                    elements.refreshDashboard.disabled = false;
                    elements.refreshDashboard.removeAttribute("aria-busy");
                }
            }
        }
    }

    function bindEvent() {
        if (elements.refreshDashboard) {
            elements.refreshDashboard.addEventListener("click", () => {
                loadDashboard();
            });
        }

        if (elements.logoutButton) {
            elements.logoutButton.addEventListener("click", async () => {
                elements.logoutButton.disabled = true;

                try {
                    if (window.Auth && typeof window.Auth.logout === "function") {
                        await window.Auth.logout();
                    } else {
                        await API.post("auth/logout.php", {});
                        window.location.replace("login.html");
                    }
                } catch (error) {
                    elements.logoutButton.disabled = false;
                    setPageMessage(
                        "Sign out could not be completed. Please try again.", 
                        "error"
                    );
                }
            });
        }

        document.addEventListener("api:unauthorized", () => {
            window.location.replace("login.html");
        });
    }

    function initializeDashboard() {
        if (state.initialized) return;

        state.initialized = true;
        cacheElements();
        const now = new Date();

        setText(
            "dashboardDate",
            new Intl.DateTimeFormat(undefined, {
                weekday: "long",
                year: "numeric",
                month: "long",
                day: "numeric"
            }).format(now)
        );

        setText("footerYear", now.getFullYear());
        bindEvent();
            
        /* User identity is loaded independently. */
        loadUser();
        loadDashboard();
    }

    if (document.readyState === "loading") {
        document.addEventListener(
            "DOMContentLoaded",
            initializeDashboard,
            { once: true }
        );
    } else {
        initializeDashboard();
    }
})();