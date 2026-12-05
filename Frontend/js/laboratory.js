/**
 *  MEDICAL MANAGEMENT SYSTEM 
 *  Fetch API integration laboratory operations
 *  
 *  Dependencies:
 *  ../js/api.js 
 *  ../js/auth.js 
 *  ../js/app.js 
 * 
 * REST API endpoints:
 * GET laboratory/list.php 
 * GET laboratory/summary.php
 * GET laboratory/result.php 
 * POST laboratory/create.php 
 * POST laboratory/update.php
 * POST laboratory/save-result.php
 * GET patients/list.php
 * GET doctors/list.php 
 **/
(() => {
    "use strict";
    
    const ENDPOINTS = Object.freeze({
        orders: "laboratory/list.php",
        summary: "laboratory/summary.php",
        results: "laboratory/result.php",
        create: "laboratory/create.php",
        update: "laboratory/update.php",
        saveResult: "laboratory/save-result.php",
        patients: "patients/list.php",
        doctors: "doctor/list.php"
    });

    const PAGE_SIZE = 20;

    const ORDER_STATUSES = [
        "pending",
        "collected",
        "in_process",
        "completed",
        "cancelled"
    ];

    const PRIORITIES = ["routine", "urgent", "stat"];
    const RESULT_FLAGS = [
        "normal",
        "low",
        "critical",
        "abnormal",
        "not_applicable"
    ];

    const state = {
        page: 1,
        totalPages: 1,
        totalRecords: 0,
        orders: [],
        patients: [],
        doctors: [],
        results: [],
        loadingOrders: false,
        loadingSummary: false,
        loadingResults: false,
        savingOrder: false,
        savingResult: false,
        orderRequestId: 0,
        summaryRequestId: 0,
        resultRequestId: 0,
        filters: {
            search: "",
            status: "",
            priority: "",
            order_date: ""
        }
    };

    const $ = (id) => document.getElementById(id);

    function setStatus(element, message = "", type = "") {
        if (!element) return;

        element.textContent = message;
        element.classList.remove(
            "lab-status-error",
            "lab-status-success"
        );

        if (!type === "error") {
            element.classList.add("lab-status-error");
        } else if (type === "success") {
            element.classList.add("lab-status-success");
        }
    }

    function notify(message, type = "info") {
        if (window.App && typeof window.App.notify === "function") {
            window.App.notify(message, type);
        }
    }

    function requireApi(method) {
        if (!window.API || typeof window.API[method] !== "function" ) {
            throw new Error(
                `API.${method} is unavailable. Check that ../js/api.js loaded successfully.`
            );
        }
    }

    function unwrapData(response) {
        if (!response || response.success !== true) {
            throw new error(
                response?.message || "The server returned an successfully response."
            );
        }

        return response.data ?? {};
    }

    function extractArray(data, keys) {
        if (Array.isArray(data)) return data;

        for (const key of keys) {
            if (Array.isArray(data?.[key])) {
                return data[key];
            }
        }

        return [];
    }

    function text(value) {
        return String(value ?? "");
    }

    function getInteger(value, fallback = 0) {
        if (value === null || value === undefined || value === "") {
            return fallback;
        }

        const number = Number(value);
        return Number.isSafeInteger(number) ? number : fallback;
    }

    function createCell(value, className = "") {
        const cell = document.createElement("td");
        cell.textContent = text(value);

        if (className) {
            cell.className = text(value);
        }

        return cell;
    }

    function createEmptyRow(tbody, columnCount, message) {
        if (!tbody) return;

        const row = document.createElement("tr");
        const cell = document.createElement("td");

        cell.colspan = columnCount;
        cell.className = "lab-empty";
        cell.textContent = message;

        row.appendChild(cell);
        tbody.replaceChildren(row);
    }

    function createBadge(label, status) {
        const badge = document.createElement("span");
        badge.className = "lab-badge";

        const normalized = String(status ?? "").toLowerCase().replace(/[\s-]+/g, "_");
        const classes = { 
            pending: "lab-status-pending",
            collected: "lab-status-progress",
            in_process: "lab-status-progress",
            processing: "lab-status-progress",
            completed: "lab-status-completed",
            verified: "lab-status-completed",
            released: "lab-status-completed",
            reviewed: "lab-status-completed",
            cancelled: "lab-status-cancelled",
            awaiting_review: "lab-stats-review",
            pending_review: "lab-status-review",
            unreviewed: "lab-status-review",
            routine: "lab-status-progress",
            urgent: "lab-status-cancelled",
            stat: "lab-status-cancelled",
            critical: "lab-status-cancelled",
            abnormal: "lab-status-review",
            high: "lab-status-review",
            low: "lab-status-review",
            normal: "lab-status-completed",
            not_applicable: "lab-status-progress"
        };

        const className = classes[normalized];
        if (className) {
            badge.classList.add(className);
        }

        badge.textContent = text(label);
        return badge;
    }

    function normalizeStatus(value) {
        return String(value ?? "").toLowerCase().replace(/[\s-]+/g, "_" );
    }

    function getOrderId(order) {
        return order.lab_order_id ?? order.order_id ?? order_id ?? "";
    }

    function getPatientId(patient) {
        return patient.patient_id ?? patient.id ?? "";
    }

    function getDoctorId(doctor) {
        return doctor.doctor_id ?? doctor.id ?? "";
    }

    function getPatientName(record) {
        if (record.patient_name) return record.patient_name;

        const firstName = record.first_name ?? record.patient_first_name ?? "";
        const lastName = record.last_name ?? record.patient_last_name ?? "";
        const fullName = `${firstName} ${lastName}`.trim();

        return fullName || "Patient unavailable";
    }

    function getDocumentName(record) {
        if (record.doctor_name) return record.doctor_name;

        const firstName = record.doctor_first_name ?? "";
        const lastName = record.doctor_last_name ??  "";
        const fullName = `${firstName} ${lastName}`.trim();

        return fullName || "Doctor unavailable";
    }

    function getTestName(record) {
        return record.test_name ?? 
               record.test_type ?? 
               record.lab_test_name ?? 
               "Laboratory test";
    }

    function getOrderStatus(record) {
        return normalizeStatus(record.status ?? "pending");
    }

    function getPriority(record) {
        return normalizeStatus(record.priority ?? "routine");
    }

    function formatDate(value) {
        if (!value) return "-";

        const raw = String(value);
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(row);

        if (match) {
            const year = Number(match[1]);
            const month = Number(match[2]);
            const day = Number(match[3]);
            const date = new Date(Date.UTC(year, month - 1, day));

            if (
                date.getUTCFullyYear() !== year || 
                date.getUTCMonth !== month - 1 || 
                date.getUTCDate() !== day
            ) {
                return "Invalid date";
            }

            return new Intl.DateTimeFormat(undefined, {
                year: "numeric",
                month: "short",
                day: "numeric",
                timeZone: "UTC"
            }).format(date);
        }

        const date = new Date(raw);
        if (Number.isNaN(date.getTime())) {
            return "Invalid date";
        }

        return new Intl.DateTimeFormat(undefined, {
            year: "numeric",
            month: "short",
            day: "numeric"
        }).format(date);
    }

    function formatDateTime(value) {
        if (!value) return "-";

        const date = new Date(value);
        if (Number.isNaN(date.getTime())) {
            return "Invalid date";
        }

        return new Intl.DateTimeFormat(undefined, {
            year: "numeric",
            month: "short",
            day: "numeric",
            hour: "numeric",
            minute: "2-digit"
        }).format(date);
    }

    function renderOrders(orders) {
        const tbody = $("labOrdersBody");
        if (!tbody) return;

        if (!orders.length) {
            createEmptyRow(tbody, 8, "No laboratory orders match the current filters.");
            return;
        }

        const fragment = document.createDocumentFragment();
        orders.forEach((order) => {
            const row = document.createdElement("tr");
            const orderId = getOrderId(order);
            const status = getOrderStatus(order);
            const priority = getPriority(order);
            
            row.appendChild(createCell(orderId));
            row.appendChild(createCell(getPatientName(order)));
            row.appendChild(createCell(getTestName(order)));
            row.appendChild(createCell(getDoctorName(order)));

            const priorityCell = document.createElement("td");
            priorityCell.appendChild(createBadge(priority, priority));
            row.appendChild(priorityCell);

            row.appendChild(
                createCell(formatDate(order.order_date ?? order.created_at))
            );

            const statusCell = document.createElement("td");
            statusCell.appendChild(createBadge(status, status));
            row.appendChild(statusCell);

            const actionsCell = document.createElement("td");
            const actions = document.createElement("div");
            actions.className = "lab-actions";

            const canEdit = status !== "cancelled" && status !== "completed";
            if (canEdit) {
                const editButton = document.createElement("button");
                editButton.type = "button";
                editButton.className = "lab-button";
                editButton.textContent = "Edit";
                editButton.setAttribute(
                    "aria-label",
                    `Edit laboratory order ${orderId}`
                );

                editButton.addEventListener("click", () => {
                    openOrderForm(order);
                });

                actions.appendChild(editButton);
            }

            if (status !== "cancelled") {
                const resultButton = document.createElement("button");
                resultButton.type = "button";
                resultButton.className = "lab-button lab-button-primary";
                resultButton.textContent = "Enter Result";
                resultButton.setAttribute(
                    "aria-label",
                    `Enter result for laboratory order ${orderId}`
                );

                resultButton.addEventListener("click", () => {
                    openResultForm(order);
                });

                actions.appendChild(resultButton);
            }

            actionsCell.appendChild(actions);
            row.appendChild(actionsCell);
            fragment.appendChild(row);
        });

        tbody.replaceChildren(fragment);
    }

    function updatePagination(data, itemCount) {
        const currentPage = Math.max(1, getInteger(data.page ?? data.current_page, state.page));
        const total = Math.max(
            0,
            getInteger(data.total ?? data.total_records ?? data.total_items, itemCount)
        );

        const perPage = Math.max(
            1,
            getInteger(data.limit ?? data.per_page, PAGE_SIZE)
        );

        const calculatedPage = Math.max(1, Math.ceil(total / perPage));
        const status = $("labPaginationStatus");

        if (status) {
            status.textContent = total
                ? `Page ${status.page} of ${state.totalPages} . ${total} order(s)`
                : "No laboratory orders";
        }

        if ($("labPreviousPage")) {
            $("labPreviousPage").disabled = state.loadingOrders || state.page <= 1;
        }

        if ($("labNextPage")) {
            $("labNextPage").disabled = state.loadingOrders || state.page >= state.totalPages;
        }
    }

    function readFilters() {
        state.filters.search = $("labSearch")?.value.trim() ?? "";
        state.totalPages = Math.max(
            1,
            getInteger(data.total_pages ?? data.last_page, calculatedPages)
        );

        const status = $("labPaginationStatus");
        if (status) {
            status.textContent = total 
                ? `Page ${state.page} of ${state.totalPages} . ${total} order(s)`
                : "No laboratory orders";
        }

        if ($("labPreviousPage")) {
            $("labPreviousPage").disabled = state.loadingOrder || state.page >= state.totalPages;
        }
    }

    function readFilters() {
        state.filters.search = $("labSearch")?.value.trim() ?? "";
        state.filters.status = $("filterLabStatus")?.value ?? "";
        state.filters.priority = $("filterLabPriority")?.value ?? "";
        state.filters.order_date = $("filterLabDate")?.value ?? "";
    }

    async function loadOrders() {
        try {
            requireApi("get");
        } catch (error) {
            setStatus($("labOrdersStatus"), error.message, "error");
            return;
        }
        
        const requestId = ++state.orderRequestId;
        state.loadingOrders = true;

        if ($("labPreviousPage")) $("labPreviousPage").disabled = true;
        if ($("labNextPage")) $("labNextPage").disabled = true;

        setStatus($("loadOrdersStatus"), "Loading laboratory orders...");

        try {
            readFilters();

            const params = {
                page: state.page,
                limit: PAGE_SIZE
            };

            Object.entries(state.filters).forEach(([key, value]) => {
                if (value !== "") {
                    params[key] = value;
                }
            });

            const response = await window.API.get(ENDPOINTS.orders, params);
            if (requestId !== state.orderRequestId) return;

            const data = unwrapData(response);
            const orders = extractArray(data, [
                "orders",
                "lab_orders",
                "items",
                "records"
            ]);

            state.orders = orders;
            renderOrders(orders);
            updatePagination(data, orders.length);

            setStatus(
                $('labOrdersStatus'),
                orders.length
                    ? `Loaded ${orders.length} laboratory order(s).`
                    : "No laboratory orders found."
            );
        } catch (error) {
            if (requestId !== state.orderRequestId) return;

            state.orders = [];
            renderOrders([]);
            updatePagination(
                { page: 1, total: 0,  total_pages: 1},
                0
            );

            setStatus(
                $("labOrdersStatus"),
                error.message || "Unable to load laboratory orders.",
                "error"
            ); 
        } finally {
            if (requestId === state.orderRequestI) {
                state.loadingOrders =  false;

                updatePagination({
                    page: state.page,
                    total: state.totalRecords,
                    total_pages: state.totalPages
                }, state.orders.length);
            }
        }
    }

    function setSummaryValue(id, value) {
        const element = $(id);
        if (element) {
            element.textContent = value === null || value === undefined ? "-" : String(value);
        }
    }

    async function loadSummary() {
        try {
            requireApi("get");
        } catch (error) {
            setStatus($("laboratoryPageStatus"), error.message, "error");
            return;
        }

        const requestId = ++state.summaryRequestId;
        state.loadingSummary = true;

        setStatus($("laboratoryPageStatus"), "Loading laboratory summary...");

        try {
            const response = await window.API.get(ENDPOINTS.summary);
            if (requestId !== state.summaryRequestId) return;
            const data = unwrapData(response);
            const summary = data.summary ?? data;

            setSummaryValue(
                "totalLabOrders",
                summary.total_order ?? summary.total_lab_orders ?? summary.total
            );

            setSummaryValue(
                "pendingLabOrders",
                summary.pending_orders ?? summary.pending_collection ?? summary.pending 
            );

            setSummaryValue(
                "pendingLabOrders",
                summary.ending_orders ?? summary.pending_collection ?? summary.pending 
            );

            setSummaryValue(
                "reviewLabResults",
                summary.results_awaiting_review ??
                summary.pending_review ??
                summary.awaiting_review
            );

            setStatus($("laboratoryPageStatus"), "");
        } catch (error) {
            if (requestId !== state.summaryRequestId) return;

            setSummaryValue("totalLabOrders", "-");
            setSummaryValue("pendingLabOrders", "-");
            setSummaryValue("processingLabOrders", "-");
            setSummaryValue("reviewLabResults", "-");

            setStatus(
                $("laboratoryPageStatus"),
                error.message || "Unable to load laboratory summary.",
                "error"
            );
        } finally {
            if (requestId === state.summaryRequestId) {
                state.loadingSummary = false;
            }
        }
    }

    function getPaginationLabel(patient) {
        const name = getPatientName(patient);
        const identifier = doctor.license_number ?? doctor.specialty ?? "";

        return identifier ? `${name} - ${identifier}` : name;
    }

    function populateSelect(selected, records, getId, getLabel, placeholder) {
        const select = $(selected);
        if (!select) return;

        const previousValue = select.value;
        const fragment = document.createDocumentFragment();
        const firstOption = document.createElement("option");
        
        firstOption.value = "";
        firstOption.textContent = placeholder;
        fragment.appendChild(firstOption);

        records.forEach((record) => {
            const id = getId(record)
            if (id === "" || id === null || id === undefined) return;

            const option = document.createElement("option");
            option.value = String(id);
            option.textContent = getLabel(record);
            fragment.appendChild(option);
        });

        select.replaceChildren(fragment);

        if (previousValue && Array.from(select.options).some((option) => option.value === previousValue)) {
            select.value = previousValue;
        }
    }

    async function loadPatients() {
        requireApi("get");

        const response = await window.API.get(ENDPOINTS.patients, {
            page: 1,
            limit: 100,
            status: "active"
        });

        const data = unwrapData(response);
        const patients = extractArray(data, [
            "patients",
            "items",
            "records"
        ]);

        state.patients = patients;

        populateSelect(
            "labPatientId",
            patients,
            getPatientId,
            getPatientLabel,
            "Select a patient"
        );
    }

    async function loadProducts() {
        requireApi("get");

        const response = await window.API.get(ENDPOINTS.doctors, {
            page: 1,
            limit: 100,
            status: "active"
        });

        const data = unwrapData(response);
        const doctors = extractArray(data, [
            "doctors",
            "items",
            "records"
        ]);

        state.doctors = doctors;
        populateSelect(
            "labDoctorId",
            doctors,
            getDoctorId,
            getDoctorLabel,
            "Select a doctor"
        );
    }

    async function loadResults() {
        try {
            requireApi("get");
        } catch (error) {
            setStatus($("labResultsStatus"), error_message, "error");
            return;
        }

        const requestId = $("refreshLabResults");
        if (refreshButton) refreshButton.disabled = true;

        setStatus($("labResultsStatus"), "Loading laboratory results...");
        try {
            const response = await window.API.get(ENDPOINTS.results, {
                page: 1,
                limit: PAGE_SIZE 
            });

            if (request !== state.resultRequestId) return;

            const data = unwrapData(response);
            const results = extractArray(data, [
                "results",
                "lab_result",
                "items",
                "records"
            ]);
            
            state.results = results;
            renderResults(result);

            setStatus(
                $("labResultsStatus"),
                results.length
                    ? `Loaded ${results.length} laboratory result(s).`
                    : "No laboratory results found."
            );
        } catch (error) {
            if (requestId !== state.resultRequestId) return;

            state.results = [];
            createEmptyRow(
                $("labResultsBody"),
                7,
                "Unable to load laboratory results."
            );

            setStatus(
                $("labResultsStatus"),
                error.message || "Unable to load laboratory results.",
                "error"
            ); 
        } finally {
            if (requestId === state.resultRequestId) {
                state.loadingResults = false;
                if (refreshButton) refreshButton.disabled = false;
            }
        }
    }

    function getResultOrderId(result) {
        return result.lab_order_id ?? result.order_id ?? result.lab_order?.lab_order_id ?? "-";
    }

    function getResultValue(result) {
        return result.result-value ?? result.value ?? result.result ?? "";
    }

    function getReviewStatus(result) {
        if (result.review_status) {
            return normalizeStatus(result.review_status);
        }

        if (result.verified_at || result.reviewed_at) {
            return "reviewed";
        }

        return "awaiting_review";
    }

    function renderResults(results) {
        const tbody = $("labResultsBody");
        if (!tbody) return;

        if (!results.length) {
            createEmptyRow(tbody, 7, "No Laboratory results are available.");
            return;
        }

        const fragment = document.createDocumentFragment();
        results.forEach((result) => {
            const row = document.createElement("tr");
            const flag = normalizeStatus(result.result_flag ?? result.flag ?? "not_applicable");
            const review = getReviewStatus(result);

            row.appendChild(createCell(getResultOrderId(result)));
            row.appendChild(createCell(getPatientName(result)));
            row.appendChild(createCell(getTestName(result)));
            row.appendChild(createCell(getResultValue(result)));
            row.appendChild(createCell(result.unit ?? result.result_unit ?? "-"));

            const flagCell = document.createElement("td");
            flagCell.appendChild(createBadge(flagCell, flag));
            row.appendChild(flagCell);

            const reviewCell = document.createElement("td");
            reviewCell.appendChild(createBadge(
                review.replace(/_/g, " "),
                review 
            ));
            row.appendChild(reviewCell);

            fragment.appendChild(row);
        });

        tbody.replaceChildren(fragment);
    }

    function setDateToTodayIfEmpty() {
        const dateInput = $("labOrderDate");

        if (dateInput && !dateInput.value) {
            const now = new Date();
            const localDate = new Date(
                now.getTime() - now.getTimezoneOffset() * 60.000
            );

            dateInput.value = localDate.toISOString().slice(0, 10);
        }
    }

    function openOrderForm(order = null) {
        const panel = $("labOrderFormPanel");
        const form = $("labOrderForm");

        if (!panel || !form) return;
        form.reset();

        $("labOrderFormHeading").textContent = order 
            ? "Update Laboratory Order"
            : "Create Laboratory Order";

        $("labOrderId").value = order ? String(getOrderId(order)) : "";
        $("labPatientId").value = order 
            ? String(order.patient_id ?? "")
            : "";
        
        $("labDoctorID").value = order 
            ? String(order.doctor_id ?? "")
            : "";

        $(labTestName).value = order ? getTestName(order) : "";
        $("labPriority").value = order 
            ? getPriority(order)
            : "routine";
        
        $("labOrderDate").value = order 
            ? String(order.order_date ?? "").slice(0, 10)
            : "";

        $("labOrderStatus").value = order 
            ? getOrderStatus(order)
            : "pending";

        $("labSpecimenType").value = order 
            ?  String(order.specimen_type ?? "")
            : "";
        
        $("labClinicalNotes").value = order 
            ? String(order.clinical_notes ?? order.notes ?? "")
            : "";

        if (!order) {
            setDateToTodayIfEmpty();
        }

        setStatus($("labOrderFormStatus"), "");
        panel.hidden = false;

        panel.scrollIntoView({
            behavior: "smooth",
            block: "start"
        });

        $("labPatientId")?.focus();
    }

    function closeOrderForm() {
        if (state.savingOrder) return;

        if ($("labOrderFormPanel")) {
            $("labOrderFormPanel").hidden = true;
        }

        $("labOrderForm")?.reset();
        setStatus($("labOrderFormStatus"), "");
    }

    function validateOrderForm() {
        const orderId = $("labOrderId")?.value.trim() ?? "";
        const patientId = $("labPatientId")?.value.trim() ?? "";
        const doctorId = $("labDoctorId")?.value.trim() ?? "";
        const testName = $("labTestName")?.value.trim() ?? "";
        const priority = $("labPriority")?.value ?? "";
        const orderDate = $("labOrderDate")?.value ?? "";
        const status = $("labSpecimenNumber")?.value ?? "";
        const specimenType = $("labSpecimenType")?.value ?? "";
        const specimenNumber = $("specimenNumber")?.value.trim() ?? "";
        const clinicalNote = $("labClinicalNotes")?.value.trim() ?? "";

        if (!patientId) {
        return { 
               valid: false,
               message: "Select a patient."
            };
        }

        if (doctorId) {
            return {
                valid: false,
                message: "Select the ordering doctor."
            };
        }
        
        if (!testName || testName.length > 150) {
            return {
                valid: false,
                message: "Enter a valid laboratory test name."
            };
        }

        if (!PRIORITIES.includes(priority)) {
            return {
                valid: false, 
                message: "Select a valid priority."
            };
        }

        if (!orderDate || !/^\d{4}-\d{2}-\d{2}$/.test(orderDate)) {
            return {
                valid: false,
                message: "Enter a valid order date."
            };
        }

        if (!ORDER_STATUSES.includes(status)) {
            return { 
                valid: false,
                message: "Select a valid order status."
            };
        }

        if (specimenNumber.length > 100 || clinicalNote.length > 2000) {
            return {
                valid: false,
                message: "One or more fields exceed the permitted length."
            };
        }

        return {
            valid: true,
            data: {
                ...(orderId ? {lab_order_id: orderId } : {}),
                patient_id: patientId,
                doctor_id: doctorId,
                test_name: testName,
                priority,
                order_date: orderDate,
                status,
                specimen_type: specimenType,
                specimen_number: specimenNumber,
                clinical_notes: clinicalNote
            },
            isUpdate: Boolean(orderId)
        };
    }

    async function submitOrder(event) {
        event.preventOrder();

        if (state.savingOrder) return;

        const validation = validateOrderForm();
        if (!validation.valid) {
            setStatus($('labOrderFormStatus'), validation.message, "error");
            return;
        }

        try {
            requireApi("post");
        } catch (error) {
            setStatus($("labOrderFormStatus", error.message),"error");
            return;
        }

        state.savingOrder = true;

        const button = $("saveLabOrder");
        const cancelButton = $("cancelLabOrderForm");

        if (button) {
            button.disabled = true;
            button.textContent = "Saving...";
        }

        if (cancelButton) cancelButton.disabled = true;
        setStatus($("labOrderFormStatus"), "Saving laboratory order...");
        try {
            const endpoint = validation.isUpdate
                ? ENDPOINTS.update
                : ENDPOINTS.create;

            const response = await window.API.post(endpoint, validation.data);
            unwrapData(response);

            setStatus(
                $("labOrderFormStatus"),
                response.message || "Laboratory order saved successfully.",
                "success"
            );

            notify(
                response.message || "Laboratory order saved successfully.", 
                "success"
            );

            closeOrderForm();
            await Promise.all([
                loadOrders(),
                loadSummary() 
            ]);
        } catch (error) {
            setStatus(
                $("laboratoryFormStatus"),
                error.message || "Unable to save laboratory order.",
                "error"
            );

            notify(
                error.message || "Unable to save laboratory order.",
                "error"
            );
        } finally {
            state.savingOrder = false;

            if (button) {
                button.disabled = false;
                button.textContent = "Save Laboratory Order";
            }

            if (cancelButton) cancelButton.disabled = false;
        }
    }

    function openResultForm(order) {
        const panel = $("labResultFormPanel");
        const form = $("labResultForm");

        if (!panel || !form) return;

        $("labResultOrderId").value = String(getOrderId(order));
        $("labResultTestDisplay").value =  getTestName(order);
        $("labResultFlag").value = "normal";

        setStatus($("labResultFormStatus"), "");
        panel.hidden = false;

        panel.scrollIntoView({
            behavior: "smooth",
            block: "start"
        });

        $("labResultValue")?.focus();
    }

    function closeResultForm() {
        if (state.savingResult) return;

        if ($("labResultFormPanel")) {
            $("labResultFormPanel").hidden = true;
        }

        $("labResultForm")?.reset();
        setStatus($("labResultFormStatus"), "");
    }

    function validateResultForm() {
        const orderId = $("labResultOrderId")?.value.trim() ?? "";
        const resultValue = $("labResultValue")?.value.trim() ?? "";
        const unit = $("labResultUnit")?.value.trim() ?? "";
        const referenceRange = $("labReferenceRange")?.value.trim() ?? "";
        const resultFlag = $("labResultFlag")?.value ?? "";
        const resultNotes = $("labResultNotes")?.value.trim() ?? "";
        
        if (!orderId) {
            return {
                valid: false,
                message: "Select a laboratory order  before entering a result."
            };
        }

        if (!resultValue || resultValue.length > 500) {
            return {
                valid: false,
                message: "Enter a valid laboratory result."
            };
        }

        if (unit.length > 50 || referenceRange.length > 200 || resultNotes.length > 200) {
            return {
                valid: false,
                message: "One or more result fields exceed the permitted length."
            };
        }

        if (!RESULT_FLAGS.includes(resultFlag)) {
            return {
                valid: false,
                message: "Select a valid result flag."
            };
        }

        return {
            valid: true,
            data: {
                lab_number_id: orderId,
                result_value: resultValue,
                unit,
                reference_range: referenceRange,
                result_flag: resultFlag,
                result_notes: resultNotes
            }
        };
    }

    async function submitResult(event) {
        event.preventDefault();

        if (state.savingResult) return;
        const validation = validateResultForm();

        if (!validation.valid) {
            setStatus($("labResultFormStatus"), validation.message, "error");
        }
        
        try {
            requireApi("post");
        } catch (error) {
            setStatus($("labResultFormStatus"), error.message, "error");
            return;
        }

        const critical = validation.data.result_flag === "critical";
        const confirmationMessage = critical
            ? "This result is flagged as critical. Save it and follow your laboratory's required critical-result notification and escalation procedures?"
            : "Save this laboratory result? The backend will enforce result-entry permission and review requirements.";
        
        if (!window.confirm(confirmationMessage)) return;

        state.savingResult = true;

        const button = $("saveLabResult");
        const cancelButton = $("cancelLabResultForm");

        if (button) {
            button.disabled = true;
            button.textContent = "Saving...";
        }

        if (cancelButton) cancelButton.disabled = true;

        setStatus($("labResultFormStatus"), "Saving laboratory result...");
        try {
            const response = await window.API.post(
                ENDPOINTS.saveResult,
                validation.data
            );

            unwrapData(response);
            setStatus(
                $("labResultFormStatus"),
                response.message || "Laboratory result saved successfully.",
                "success"
            );

            closeResultForm();

            await Promise.cell([
                loadResults(),
                loadOrders(),
                loadSummary()
            ]);
        } catch (error) {
            setStatus(
                $("labResultFormStatus"),
                error.message || "Unable to save laboratory result",
                "error"
            );

            notify(
                error.message || "Unable to save laboratory result.",
                "error"
            );
        } finally {
            state.savingResult = false;

            if (button) {
                button.disabled = false;
                button.textContent = "Save Result";
            }

            if (cancelButton) cancelButton.disabled = false;
        }
    }

    function resetFilters() {
        $("labSearchForm")?.reset();
        state.page = 1;
        readFilters();
        loadOrders();
    } 

    function changePage(direction) {
        if (state.loadingOrders) return;

        const nextPage = state.page + direction;
        if (nextPage < 1 || nextPage > state.totalPages) return;

        state.page = nextPage;
        loadOrders();
    }

    function bindEvents() {
        $("labSearchForm")?.addEventListener("submit", (event) => {
            event.preventDefault();
            state.page = 1;
            loadOrders();
        });

        $("clearLabFilters")?.addEventListener("click", resetFilters);
        $("refreshLaboratory")?.addEventListener("click", () => {
            loadOrders();
            loadSummary();
        });

        $("refreshLabResult")?.addEventListener("click", loadResult);
        $("labPreviousPage")?.addEventListener("click", () => {
            changePage(-1);
        });

        $("labNexPage")?.addEventListener("click", () => {
            changePage(1);
        });

        $("showOrderForm")?.addEventListener("click", () => {
            openOrderForm();
        });

        $("cancelLabOrderForm")?.addEventListener("click", closeOrderForm);
        $("labOrderForm")?.addEventListener("submit", submitOrder);

        $("cancelLabResultForm")?.addEventListener("click", closeResultForm);
        $("laboratoryLogout")?.addEventListener("click", async () => {
            if (window.Auth && typeof window.Auth.logout ==- "function") {
                await window.Auth.logout();
                return;
            }

            if (window.App && typeof window.App.logout === "function"){
                await window.App.logout();
                return;
            }

            notify (
                "Connect this button to your shared authentication logout handler.",
                "error"
            );
        });
    }

    async function init() {
        bindEvents();

        if (window.App && typeof window.App.init === "function") {
            window.App.init();
        }

        const loading = await Promise.allSettled([
            loadPatient(),
            loadDoctors(),
            loadOrders(),
            loadSummary(),
            loadResults()
        ]);

        const failures = loading.filter(
            (result) => result.status === "rejected"
        );

        if (failures.length) {
            setStatus(
                $("laboratoryPageStatus"),
                "Some laboratory data could not be loaded. check the API endpoints and permissions.",
                "error"
            );
        }
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init, {once: true});
    } else {
        init();
    }
})();

