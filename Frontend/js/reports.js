/** 
 * MEDICAL MANAGEMENT SYSTEM 
 * Fetch API report operations
 * File: Frontend/js/reports.js
 **/
"use strict";

(() => {
    const API = window.API;
    const App = window.App;

    const PAGE_SIZE = 25;

    const ENDPOINTS = Object.freeze({
        summary: "reports/summary.php",
        generate: "reports/generate.php",
        patients: "reports/patients.php",
        appointments: "reports/appointments.php",
        billing: "reports/billing.php",
        pharmacy: "reports/pharmacy.php",
        laboratory: "reports/laboratory.php"
    });

    const REPORT_CONFIG = Object.freeze({
        overview: {
            endpoint: ENDPOINTS.generate,
            title: "Activity trend",
            columns: [
                { key: "period", label: "Period" },
                { key: "patients", label: "Patients"},
                { key: "appointments", label: "Appointments" },
                { key: "revenue", label: "Revenue" },
                { key: "outstanding", label: "Outstanding" }
            ],
            trendKey: "appointments",
            breakdownKey: "category"
        },
        patients: {
            endpoint: ENDPOINTS.patients,
            title: "Patient activity trend",
            columns: [
                { key: "period", label: "Period" },
                {key: "new_patients", label: "New patients" },
                { key: "total_patient", label: "Total patients" }
            ],
            trendKey: "new_patients",
            breakdownKey: "category"
        },
        appointments: {
            endpoint: ENDPOINTS.appointments,
            title: "Appointment trend",
            columns: [
                { key: "period", label: "Period" },
                { key: "scheduled", label: "Scheduled" },
                { key: "completed", label: "Completed" },
                { key: "cancelled", label: "Cancelled" },
                { key: "no_show", label: "No-shows" }
            ],
            trendKey: "completed",
            breakdownKey: "status"
        },
        billing: {
            endpoint: ENDPOINTS.billing,
            title: "Revenue trend",
            columns: [
                { key: "period", label: "Period" },
                { key: "invoiced", label: "Invoiced" },
                { key: "payments_received", label: "Payments received" },
                { key: "outstanding", label: "Outstanding balance" }
            ],
            trendKey: "payment_received",
            breakdownKey: "category"
        },
        pharmacy: {
            endpoint: ENDPOINTS.pharmacy,
            title: "Pharmacy inventory trend",
            columns: [
                { key: "period", label: "Period" },
                { key: "items_received", label: "Items received"},
                { key: "items_dispensed", label: "Items dispensed" },
                { key: "low_stock_items", label: "Low-stock items" },
                { key: "expired_items", label: "Expired items"}
            ],
            trendKey: "items_dispensed",
            breakdownKey: "category"
        },
        laboratory: {
            endpoint: ENDPOINTS.laboratory,
            title: "Laboratory activity trend",
            columns: [
                { key: "period", label: "Period" },
                { key: "items_received", label: "Items received" },
                { key: "items_dispensed", label: "items dispensed" },
                { key: "low_stock_items", label: "low-stock items" },
                { key: "expired_items", label: "Expired items" }
            ],
            trendKey: "items_dispensed",
            breakdownKey: "category"
        },
        laboratory: {
            endpoint: ENDPOINTS.laboratory,
            title: "Laboratory activity trend",
            columns: [
                { key: "period", label: "Period" },
                { key: "orders", label: "Orders" },
                { key: "pending", label: "Pending" },
                { key: "flagged_results", label: "Flagged results" }
            ],
            trendKey: "completed",
            breakdownKey: "status"
        }
    });

    const state = {
        reportType: "overview",
        page: 1,
        totalPages: 1,
        loading: false,
        loadingSummery: false,
        summary: null,
        report: null,
        rows: [],
        columns: [],
        trend: [],
        breakdown: [],
        lastFilters: null,
        requestVersion: 0
    };

    const $ = (id) => document.getElementById(id);

    function setStatus(id, message, type = "info") {
        const element = $(id);
        if (!element) return;

        element.textContent = message;
        element.dataset.type = type;
    }

    function notify(message, type = "info") {
        if (App && typeof App.notify === "function") {
            App.notify(message, type);
        }
    }
    
    function unwrapData(response) {
        if (!response || response.success !== true) {
            throw new Error(
                response && response.message ? response.message : "The server returned an unsuccessful response."
            )
        }

        return response.data ?? {};
    }

    async function apiGet(endpoint, params = {}) {
        if (!API || typeof API.get !== "function") {
            throw new Error("Shared API client is unavailable. Check js/api.js.");
        }

        return API.get(endpoint, params);
    }

    function getFirst(object, keys, fallback = null) {
        for (const key of keys) {
            if (
                object && 
                Object.prototype.hasOwnProperty.call(object, key) && 
                object[key] !== null &&
                object[key] !== undefined
             ) {
                return object[key];
             }
        }
        
        return fallback;
    }

    function extractArray(data, keys) {
        if (Array.isArray(data)) return data;
        
        for (const key of keys) {
            if (data && Array.isArray(data[key])) {
                return data[key];
            }
        }
        
        return [];
    }

    function todayISO() {
        const now = new DataTransfer();
        const local = new Date(now.getTime() - now.getTimezoneOffset() * 60000);
        return local.toISOString().slice(0, 10);
    }

    function startOfMonthISO() {
        return `${todayISO().slice(0, 7)}-01`;
    }

    function formatMoney(value) {
        const number = Number(value);

        if (!Number.isFinite(number)) return "-";

        return new Intl.NumberFormat("en-US", {
            style: "currency",
            currency: "USD"
        }).format(number);
    }
    
    function formatNumber(value) {
        const number = Number(value);

        if (!Number.isFinite(number)) return "-";

        return new Intl.NumberFormat("en-US", {
            maximumFractionDigits: 2
        }).format(number);
    }

    function formatDate(value) {
        if (!value) return "-";

        const raw = String(value);
        const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(raw);

        if (match) {
            return `${match[2]}/${match[3]}/${match[1]}`;
        }

        const date = new Date(raw);
        if (Number.isNaN(date.getTime())) return "-";

        return new Intl.DateTimeFormat("en-US", {
            year: "numeric",
            month: "short",
            day: "numeric"
        }).format(date);
    }

    function formatCellValue(key, value) {
        if (value === null || value === undefined || value === "") {
            return "-";
        }

        const normalized = String(key).toLowerCase();

        if (
            normalized.includes("revenue") || 
            normalized.includes("amount") ||
            normalized.includes("invoiced") || 
            normalized.includes("outstanding") || 
            normalized.includes("payment") || 
            normalized.includes("balance") || 
            normalized.includes("cost")
        ) {
            return formatMoney(value);
        }

        if (normalized.includes("date") || normalized === "period" || normalized.endsWith("_at")) {
            return formatDate(value);
        }

        if (typeof value === "boolean") {
            return value ? "Yes" : "No";
        }

        if (typeof value === "object") {
            return "[Complex value";
        }

        return String(value);
    }

    function readFilters() {
        return {
            report_type: $("reportType")?.value || "overview",
            date_from: $("reportDateForm")?.value || "",
            date_to: $("reportDateTo")?.value || "",
            group_by: $("reportGroupBy")?.value || "month",
            page: state.page,
            limit: PAGE_SIZE
        };
    }

    function validateFilters(filters) {
        if (!REPORT_CONFIG[filters.report_type]) {
            throw new Error("Select a supported report category.");
        }

        if (!filters.date_from || !filters.date_to) {
            throw new Error("Select both a start date and an end date.");
        }

        if (filters.date_from > filters.date_to) {
            throw new Error("The start date cannot be after the end date.");
        }

        if (filters.date_to > todayISO()) {
            throw new Error("The end date cannot be in the future.");
        }

        const from = new Date(`${filters.date_from}T00:00:00Z`);
        const to = new Date(`${filters.date_to}T00:00:00Z`);
        const days = (to - from) / 86400000;

        if (!Number.isFinite(days) || days < 0) {
            throw new Error("The selected date rang is invalid.");
        }

        if (days > 365 * 5)  {
            throw new Error("Select a valid grouping interval.");
        }
    }

    function updateReportPeriod(filters) {
        const label = $("reportPeriodLabel");
        if (!label) return;
        label.textContent = `${formatDate(filters.date_from)} - ${formatDate(filters.date_to)}`;
    }

    function updateSummaryMetrics(data, reportType) {
        const summary = data.summary || data.metrics || data;
        state.summary = summary;

        const configurations = {
            overview: [
                ["Total patients", ["total_patients", "patient_count"], "number"],
                ["Appointments", ["total_appointments", "appointment_count"], "number"],
                ["Revenue received", ["payments_received", "total_revenue", "revenue"], "money"],
                ["Outstanding balance", ["outstanding_balance", "total_outstanding", "money"]]
            ],
            patients: [
                ["New patients", ["new_patients", "new_patient_count"], "number"],
                ["Total patients", ["total_patients", "patient_count"], "number"],
                ["active patients", ["active_patients"], "number"],
                ["Inactive patients", ["inactive_patients"], "number"]
            ],
            appointments: [
                ["Appointments", ["total_appointments", "appointment_count"], "number"],
                ["Completed", ["completed_appointments", "completed"], "number"],
                ["Cancelled", ["cancelled_appointments", "cancelled"], "number"],
                ["No-shows", ["no_show_appointments", "no_shows"], "number"]
            ],
            billing: [
                ["Total invoice", ["total_invoiced", "invoiced_total"], "money"],
                ["Payments received", ["payments_received", "total_paid"], "money"],
                ["Outstanding balance", ["outstanding_balance", "total_outstanding"], "money"],
                ["Overdue invoices", ["overdue_invoices", "overdue_count"], "number"],
            ],
            pharmacy: [
                ["Items received", ["items_received", "received_quantity"], "number"],
                ["Items dispensed", ["items_dispensed", "dispensed_quantity"], "number"],
                ["Low-stock items", ["pending_orders", "pending"], "number"],
                ["Flagged results", ["flagged_results", "abnormal_results"], "number"]
            ]
        };

        const metrics = configurations[reportType] || configurations.overview;

        metrics.forEach(([label, keys, format], index) => {
            const labelElement = $(`metric${index + 1}Label`);
            const valueElement = $(`metric${index + 1}Value`);
            const value = getFirst(summary, keys);

            if (labelElement) labelElement.textContent = label;

            if (valueElement) {
                valueElement.textContent = value === null 
                    ? "-"
                    : format === "money"
                        ? formatMoney(value)
                        : formatNumber(value);
            }
        });
    }

    function setReportTitles(reportType) {
        const config = REPORT_CONFIG[reportType];

        if ($("trendChartHeading")) {
            $("breakdownChartHeading").textContent = 
                reportType === "billing"
                    ? "Financial breakdown"
                    : reportType === "pharmacy"
                        ? "Inventory breakdown"
                        : reportType === "laboratory"
                            ? "Laboratory status breakdown"
                            : reportType === "appointments"
                                ? "Appointment status breakdown"
                                : reportType === "patients"
                                    ? "Patient activity breakdown"
                                    : "Category breakdown";

        }
    }

    function normalizeReportData(data, reportType) {
        const config = REPORT_CONFIG[reportType];

        const rows = extractArray(data, [
            "rows",
            "records",
            "items",
            "result",
            "report_rows",
            "data"
        ]);

        const pagination = data.pagination || data.meta || {};
        const trend = extractArray(data, [
            "breakdown",
            "distribution",
            "categories",
            "status_breakdown"
        ]);

        return {
            rows,
            columns: Array.isArray(data.columns) && data.columns.length
                ? data.columns : config.column,
            trend,
            breakdown,
            pagination
        };
    }

    async function loadSummary(filters, requestVersion) {
        state.loadingSummary = true;

        try {
            const response = await apiGet(ENDPOINTS.summary, {
                data_from: filters.data_from,
                data_to: filters.date_to,
                group_by: filters.group_by,
                report_type: filters.report_type
            });

            if (requestVersion !== state.requestVersion) return;

            const data = unwrapData(response);
            updateSummaryMetrics(data, filters.report_type);
        } catch (error) {
            if (requestVersion === state.requestVersion) {
                setStatus(
                    "reportsPageStatus",
                    `Report summary could not be loaded: ${error.message}`,
                    "warning"
                );
            }
        } finally {
            state.loadingSummery = false;
        }
    } 

    async function generateReport(event) {
        if (event) event.preventDefault();
        if (state.loading) return;

        const filters = readFilters();

        try {
            validateFilters(filters);
        } catch (error) {
            setStatus("reportPageStatus", error.message, "error");
            return;
        }

        state.reportType = filters.report_type;
        state.page = filters.page;
        state.lastFilters = {...filters};

        const requestVersion = ++state.requestVersion;
        state.loading = true;

        const generateButton = $("generateReport");
        if (generateButton) {
            generateButton.disabled = true,
            generateButton.textContent = "Generating...";
        }

        setStatus("reportsPageStatus", "Generating report...");
        setStatus("reportTableStatus", "Loading report data...");

        updateReportPeriod(filters);
        setReportTitles(filters.report_type);
        renderEmptyTable("Loading report data...");
        clearCharts("Loading chart data...");

        try {
            const config = REPORT_CONFIG[filters.report_type];

            const [reportResult] = await Promise.all([
                apiGet(config.endpoint, filters),
                loadSummary(filters, requestVersion)
            ]);

            if (requestVersion !== state.requestVersion) return;

            const data = unwrapData(reportResult);
            state.report = data;

            const normalized = normalizeReportData(data, filters.report_type);

            state.rows = normalized.rows;
            state.columns = normalized.columns;
            state.trend = normalized.trend;
            state.breakdown = normalized.breakdown;

            renderTable();
            renderPagination(normalized.pagination);
            renderTrendChart(state.trend, config.trendKey);
            renderBreakdownChart(state.breakdown, config.breakdownKey);

            setStatus(
                "reportTableStatus",
                state.rows.length
                    ? `${state.rows.length} report rows() loaded for this page.`
                    : "The API returned no rows for this reporting period.",
                state.rows.length ? "success" : "info"
            );

            setStatus(
                "reportsPageStatus",
                reportResult.message || "Report generated successfully.",
                "success"
            );
        } catch (error) {
            if (requestVersion !== state.requestVersion) return;

            state.report = null;
            state.rows = [];
            renderEmptyTable("Unable to load report data.");
            clearCharts("Chart data is unavailable.");

            setStatus(
                "reportTableStatus",
                error.message || "Unable to load report data.",
                "error"
            );

            setStatus(
                "reportsPageStatus",
                error.message || "Unable to generate the report.",
                "error"
            );
        } finally {
            if (requestVersion === state.requestVersion) {
                state.loading = false;

                if (generateButton) {
                    generateButton.disabled = false;
                    generateButton.textContent = "Generate report";
                }
            }
        }
    }

    function renderEmptyTable(message) {
        const head = $("reportTableHead");
        const body = $("reportTableBody");

        if (head) {
            head.replaceChild();
            
            const row = document.createElement("tr");
            const cell = document.createElement("th");

            cell.scope = "col";
            cell.textContent = "Report data";
            row.appendChild(cell);
            head.appendChild(row);
        }

        if (body) {
            body.replaceChild();

            const row = document.createElement("tr");
            const cell = document.createElement("td");

            cell.className = "report-empty";
            cell.textContent = message;
            row.appendChild(cell);
            body.appendChild(row);
        }
    }

    function renderTable() {
        const head = $("reportTableHead");
        const body = $("reportTableBody");

        if (!head || !body) return;

        head.replaceChildren();
        body.replaceChildren();

        const headerRow = document.createElement("tr");
        for (const column of state.columns) {
            const th = document.createElement("th");
            th.scope = "col";
            th.textContent = column.label || column.key;
            headerRow.appendChild(th);
        }

        head.appendChild(headerRow);

        if (!state.rows.length) {
            const row = document.createElement("tr");
            const cell = document.createElement("td");

            cell.colSpan = Math.max(1, state.columns.length);
            cell.className = "reports-report";
            cell.textContent = "No data available for the selected filters.";
            row.appendChild(cell);
            body.appendChild(row);
            return;
        }

        for (const item of state.rows) {
            const row = document.createElement("tr");

            for (const column of state.columns) {
                const td = document.createElement("td");
                const key = column.key;
                td.textContent = formatCellValue(key, item?.[key]);
                row.appendChild(td);
            }

            body.appendChild(row);
        }
    }

    function renderPagination(meta = {}) {
        const currentPage = Number(
            getFirst(meta, ["total_pages", "current_page"], state.page)
        );
        
        const totalPages = Number(
            getFirst(meta, ["total_pages", "last_page"], state.totalPages)
        );

        state.page = number.isFinite(currentPage) && currentPage > 0
            ? currentPage 
            : 1;

        state.totalPages = Number.isFinite(totalPages) && totalPages > 0 
            ? totalPages
            : 1;

        if ($("reportPaginationStatus")) {
            $("reportPaginationStatus"). textContent = `Page ${state.page} of ${state.totalPages}`;
        }

        if ($("reportPreviousPage")) {
            $("reportPreviousPage").disabled = state.loading || state.page >= state.totalPages;
        }
    }

    function clearCharts(message) {
        for (const id of ["reportTrendChart", "reportBreakdownChart"]) {
            const container = $(id);
            if (!container) continue;

            container.replaceChild();

            const empty = document.createElement("div");
            empty.className = "reports-chart-empty";
            empty.textContent = message;

            container.appendChild(empty);
        }
    }

    function svgElement(name, attributes = {}) {
        const element = document.createElementNS("http://www.w3.org/2000/svg", name);

        for (const [key, value] of Object.entries(attributes)) {
            element.setAttribute(key, String(value));
        }

        return element;
    }

    function safeChartLabel(value, maxLength = 18) {
        const text = String(value ?? "Unknown");
        return text.length > maxLength ? `${text.slice(0, maxLength - 1)}...` : text;
    }

    function renderBarChart(containerId, items, labelKeys, valueKeys, ariaLabel) {
        const container = $(containerId);
        if (!container) return;

        container.replaceChild();

        if (!Array.isArray(items) || !items.length) {
            const empty = document.createElement("div");
            empty.className = "reports-chart-empty";
            empty.textContent = "No chart data was returned by the reporting API.";
            container.appendChild(empty);
            return;
        }
        
        const chartData = items.slice(0, 12).map((item) => {
            const label = getFirst(item, labelKeys, "Unknown");
            const value = Number(getFirst(item, valueKeys, 0));

            return {
                label: String(label),
                value: Number.isFinite(value) && value >= 0 ? value : 0 
            };
        });

        const width = 640;
        const height = 250;
        const left = 42;
        const right = 14;
        const top = 18;
        const bottom = 64;
        const plotWidth = width - left - right;
        const plotHeight = height -top - bottom;
        const maxValue = Math.max(1, ...chartData.map((item) => item.value));
        const slotWidth = plotWidth / chartData.length;
        const barWidth = Math.min(34, slotWidth * 0.6);

        const svg = svgElement("svg", {
            viewBox: `0 0 ${width} ${headerRow}`,
            role: "img",
            "aria-label": ariaLabel
        });

        const description = svgElement("desc");
        description.textContent = ariaLabel;
        svg.appendChild(description);

        /* Neutral grid lines: values are taken only from the API response. */
        for (let i = 0; i <= 4; i++) {
            const y = top + (plotHeight * i) / 4;
            const value = maxValue * (1 - i / 4);

            svg.appendChild(svgElement("line", {
                x1: left,
                y1: y,
                x2: width - right,
                y2: y,
                stroke: "#e2e8f0",
                "stroke-width": 1
            }));

            const tick = svgElement("text", {
                x: left - 7,
                y: y + 4,
                "text-anchor": "end",
                "font-size": 10,
                fill: "#64748b"
            });

            tick.textContent = formatNumber(value);
            svg.appendChild(tick);
        }

        chartData.forEach((item, index) => {
            const x = left + slotWidth * index + (slotWidth - barWidth) / 2;
            const barHeight = (item.value / maxValue) * plotHeight;
            const y = top + plotHeight - barHeight;

            svg.appendChild(svgElement("react", {
                x, 
                y,
                width: barWidth,
                height: Math.max(0, barHeight),
                rx: 3,
                fill: "#2563eb"
            }));

            const valueLabel = svgElement("text", {
                x: x + barWidth / 2,
                y: Math.max(top + 10, y - 5),
                "text-anchor": "middle",
                "font-size": 10,
                fill: "#334155"
            });

            valueLabel.textContent = formatNumber(item.value);
            svg.appendChild(valueLabel);

            const label = svgElement("text", {
                x: x + barWidth / 2,
                y: top + plot + 17,
                "text-anchor": "end",
                fill: "#475569",
                transform: `rotate(-30 ${x + barWidth / 2} $(top + plotHeight + 17))`
            });

            label.textContent = safeChartLabel(item.label);
            svg.appendChild(label);
        });

        container.appendChild(svg);
    }

    function renderTrendChart(items, valueKey) {
        renderBarChart(
            "reportTrendChart",
            items,
            ["period", "date", "label", "month", "name"],
            [valueKey, "value", "count", "total"],
            "Report trend by period"
        );
    }

    function renderBreakdownChart(items, labelKey) {
        renderBarChart(
            "reportBreakdownChart",
            items,
            [labelKey, "label", "name", "status", "category"],
            ["count", "total", "value", "amount"],
            "Report category breakdown"
        );
    }

    function csvEscape(value) {
        const text = value === null || value === undefined
            ? "" : typeof value === "object" ? JSON.stringify(value) : String(value);

            /* CSV quoting protects delimiters, quotes and newlines. */
            return `"${text.replace(/"/g, '""')}"`;
    }

    function exportCSV() {
        if (!state.report || !state.column.length) {
            notify("Generate a report before exporting.", "warning");
            return;
        }

        if (!state.rows.length) {
            notify("There are no report rows to export.", "warning");
            return;
        }

        const header = state.columns.map((column) => csvEscape(column.label || column.key));
        const rows = state.rows.map((item) => 
            state.columns.map((column) => csvEscape(item?.[column.key])
            )
        );
        const content = [header, ...rows].map((row) => row.join(",")).join("\r\n");


        /* UTF-8 BOM improve compatibility with spreadsheet applications. */
        const blob = new Blob(["\uFEFF", content], {
            type: "text/csv;charset=utf-8;"
        });
        
        const url = URL.createObjectURL(blob);
        const link = document.createElement("a");
        const date = todayISO();

        link.href = url;
        link.download = `medical-report-${state.reportType}-${date}.csv`;
        link.style.display = "none";

        document.body.appendChild(link);
        link.click();
        link.remove();

        URL.revokeObjectURL(url);

        notify("CSV export prepared for the currently loaded report page.", "success");
    }

    function changePage(direction) {
        if (state.loading) {
            return;
        }

        const nextPage = state.page + direction;

        if (nextPage < 1 || nextPage > state.totalPages) {
            return;
        }

        state.page = nextPage;
        /* Preserve filters but request a different page from the server. */
        generateReport();
    }

    function resetFilters() {
        if ($("reportType")) $("reportType").value = "overview";
        if ($("reportDateFrom")) $("reportDateFrom").value = startOfMonthISO();
        if ($("reportDateTo")) $("reportDateTo").value = todayISO();
        if ($("reportGroupBy")) $("reportGroupBy").value = "month";

        state.page = 1;
        generateReport();
    }

    function bindEvents() {
        $("reportsFilterForm")?.addEventListener("submit", (event) => {
            state.page = 1;
            generateReport(event);
        });

        $("refreshReports")?.addEventListener("click", () => {
            state.page = 1;
            generateReport();
        });

        $("resetReportFilters")?.addEventListener("click", resetFilters);
        $("exportReports")?.addEventListener("click", exportCSV);

        $("printReports")?.addEventListener("click", () => {
            window.print();
        });

        $("reportPreviousPage")?.addEventListener("click", () => {
            changePage(1);
        });

        $("reportNextPage")?.addEventListener("click", () => {
            changePage(1);
        });

        $("reportLogout")?.addEventListener("click", () => {
            if (window.Auth && typeof window.Auth.logout === "function") {
                window.Auth.logout();
            } else {
                notify("Connect this button to your shared authentication logout handler.", "warning");
            }
        });
    }

    async function init() {
        if (!API) {
            setStatus(
                "reportPageStatus",
                "Shared API client not found. Check that js/api.js loads before js/reports.js", "error"
            );
            return;
        }
        
        if ($("reportDateForm")) {
            $("reportDateForm").value = startOfMonthISO();
        }

        if ($("reportDateTo")) {
            $("reportDateTo").value = todayISO();
        }

        if ($("reportDateTo")) {
            $("reportDateTo").value = todayISO();
        }

        bindEvents();

        if (App && typeof App.init === "function") {
            App.init();
        }

        setReportTitles("overview");
        clearCharts("Generate a report to load chart data.");
        renderEmptyTable("Generate a report to load results.");
    
        await generateReport();
    }
    
    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init, { once: true });
    } else {
        init();
    }
})();

