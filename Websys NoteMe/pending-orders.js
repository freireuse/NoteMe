
// ========================================
// NOTEME PENDING ORDERS
// ========================================

const loadOrders = (key, fallback = []) => {
    try {
        return JSON.parse(localStorage.getItem(key)) ?? fallback;
    } catch {
        return fallback;
    }
};

const pesoOrders = amount =>
    "₱" + Number(amount || 0).toLocaleString("en-PH");

const escapeHTML = value =>
    String(value ?? "").replace(/[&<>"']/g, char => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#039;"
    })[char]);


// ========================================
// FORMAT DATE
// ========================================

function formatDate(date) {
    if (!date) return "Not available";

    return new Date(date).toLocaleDateString("en-PH", {
        year: "numeric",
        month: "long",
        day: "numeric"
    });
}


// ========================================
// GET ALL ORDERS
// ========================================

// Customization requests come from MySQL through customization.php
let customRequests = [];
// Ready-made product orders come from MySQL through orders.php
let productOrders = [];
// True when the server says nobody is logged in as a customer
let loggedOut = false;

async function loadCustomRequests() {
    loggedOut = false;

    try {
        const response = await fetch("customization.php?action=my_requests");
        const data = await response.json();

        // 401 means not logged in, so show no requests
        if (response.status === 401) { customRequests = []; loggedOut = true; }
        else if (response.ok && data.ok) customRequests = data.requests;
    } catch {
        // Keep the last list if the server cannot be reached
    }

    try {
        const response = await fetch("orders.php?action=my_orders");
        const data = await response.json();

        if (response.status === 401) { productOrders = []; loggedOut = true; }
        else if (response.ok && data.ok) productOrders = data.orders;
    } catch {
        // Keep the last list if the server cannot be reached
    }

    const activeFilter =
        document.querySelector("[data-filter].active")?.dataset.filter || "all";

    renderPendingOrders(activeFilter);
}

function getAllOrders() {
    const regularOrders = productOrders;

    const orders = [
        ...regularOrders.map(order => ({
            ...order,
            type: "template"
        })),

        ...customRequests.map(request => ({
            ...request,
            type: "customization"
        }))
    ];

    return orders.sort((a, b) =>
        new Date(b.createdAt || b.date || 0) -
        new Date(a.createdAt || a.date || 0)
    );
}


// ========================================
// STATUS
// ========================================

const PAYMENT_LABEL = {
    pending: "Awaiting payment confirmation",
    paid: "Paid",
    failed: "Failed"
};

function getStatus(order) {
    const status = String(order.status || "pending").toLowerCase();

    if (status === "delivered") {
        return {
            label: "Delivered",
            className: "delivered"
        };
    }

    if (status === "progress" || status === "in-progress") {
        return {
            label: "In Progress",
            className: "progress"
        };
    }

    return {
        label: "Pending Admin Confirmation",
        className: "pending"
    };
}


// ========================================
// UPDATE SUMMARY CARDS
// ========================================

function updateOrderSummary(orders) {
    const total = orders.length;

    const pending = orders.filter(order =>
        !order.status || order.status.toLowerCase() === "pending"
    ).length;

    const progress = orders.filter(order => {
        const status = String(order.status || "").toLowerCase();
        return status === "progress" || status === "in-progress";
    }).length;

    const delivered = orders.filter(order =>
        String(order.status || "").toLowerCase() === "delivered"
    ).length;

    if (document.getElementById("totalOrders")) {
        document.getElementById("totalOrders").textContent = total;
    }

    if (document.getElementById("pendingOrders")) {
        document.getElementById("pendingOrders").textContent = pending;
    }

    if (document.getElementById("progressOrders")) {
        document.getElementById("progressOrders").textContent = progress;
    }

    if (document.getElementById("deliveredOrders")) {
        document.getElementById("deliveredOrders").textContent = delivered;
    }
}


// ========================================
// ESTIMATED COMPLETION
// ========================================

function addBusinessDays(startDate, days) {
    const date = new Date(startDate);
    let count = 0;

    while (count < days) {
        date.setDate(date.getDate() + 1);

        if (date.getDay() !== 0 && date.getDay() !== 6) {
            count++;
        }
    }

    return date;
}

function getEstimate(order) {
    if (order.type !== "customization") return "";

    if (!order.confirmedAt) {
        return `
            <p>
                <strong>Estimated Completion:</strong>
                After admin confirmation
            </p>
        `;
    }

    return `
        <p>
            <strong>Estimated Completion:</strong>
            ${formatDate(addBusinessDays(order.confirmedAt, 3))}
        </p>
        <small>3 business days after confirmation</small>
    `;
}


// ========================================
// ORDER DETAILS
// ========================================

function getOrderDetails(order) {
    if (order.type === "customization") {
        return `
            <p><strong>Type:</strong> Customization Request</p>
            <p><strong>Template:</strong> ${escapeHTML(order.template)}</p>
            <p><strong>Color Palette:</strong> ${escapeHTML(order.palette)}</p>
            <p><strong>Notes:</strong> ${escapeHTML(order.notes || "None")}</p>
            <p><strong>Price:</strong> ${pesoOrders(order.startingPrice)}</p>
            <p><strong>Customer:</strong> ${escapeHTML(order.name || "Not specified")}</p>
            <p><strong>Address:</strong> ${escapeHTML(order.address || "Not specified")}</p>
            <p><strong>Payment Method:</strong> ${escapeHTML(order.payment || "Not specified")}</p>
            <p>
                <strong>Payment Status:</strong>
                ${escapeHTML(PAYMENT_LABEL[order.paymentStatus] || "Awaiting payment confirmation")}
            </p>
        `;
    }

    const items = Array.isArray(order.items) ? order.items : [];

    return `
        <p><strong>Type:</strong> Ready-made Products</p>

        ${items.map(item => `
            <p>
                ${escapeHTML(item.name)}
                × ${Number(item.qty || 1)}
                - ${pesoOrders(Number(item.price || 0) * Number(item.qty || 1))}
            </p>
        `).join("")}

        <p><strong>Total:</strong> ${pesoOrders(order.total)}</p>

        <p>
            <strong>Payment Method:</strong>
            ${escapeHTML(order.payment || "Not specified")}
        </p>

        <p>
            <strong>Payment Status:</strong>
            ${escapeHTML(PAYMENT_LABEL[order.paymentStatus] || "Pending")}
        </p>
    `;
}


// ========================================
// RENDER ORDERS
// ========================================

function renderPendingOrders(filter = "all") {

    // FIXED: HTML uses ordersList, not ordersContainer
    const container = document.getElementById("ordersList");

    if (!container) {
        console.error("Missing ordersList element in HTML.");
        return;
    }

    const allOrders = getAllOrders();

    // Update summary cards
    updateOrderSummary(allOrders);

    let orders = allOrders;

    if (filter !== "all") {
        orders = allOrders.filter(order => {
            const status = String(order.status || "pending").toLowerCase();

            if (filter === "progress") {
                return status === "progress" || status === "in-progress";
            }

            return status === filter;
        });
    }

    if (loggedOut) {
        container.innerHTML = `
            <div class="empty-orders">
                <h3>Please log in</h3>
                <p class="orders-login-note">
                    <a href="login.html">Log in</a> or
                    <a href="signup.html">create an account</a>
                    to see your orders.
                </p>
            </div>
        `;
        return;
    }

    if (orders.length === 0) {
        container.innerHTML = `
            <div class="empty-orders">
                <h3>No orders yet</h3>
                <p>Your submitted orders will appear here.</p>
            </div>
        `;
        return;
    }

    container.innerHTML = orders.map(order => {
        const status = getStatus(order);

        return `
            <article class="order-card">

                <div class="order-card-header">
                    <div>
                        <span class="order-number">
                            ${escapeHTML(order.id || "NoteMe Order")}
                        </span>

                        <h3>
                            ${order.type === "customization"
                                ? "Customization Request"
                                : "Ready-made Product Order"}
                        </h3>
                    </div>

                    <span class="order-status ${status.className}">
                        ${status.label}
                    </span>
                </div>

                <div class="order-card-body">

                    ${order.type === "template"
                        ? `<p><strong>Customer:</strong> ${escapeHTML(order.name)}</p>`
                        : ""
                    }

                    ${getOrderDetails(order)}

                    <p>
                        <strong>Date Submitted:</strong>
                        ${formatDate(order.createdAt || order.date)}
                    </p>

                    ${order.confirmedAt
                        ? `<p><strong>Confirmed:</strong> ${formatDate(order.confirmedAt)}</p>`
                        : ""
                    }

                    ${getEstimate(order)}

                    ${order.completedAt
                        ? `<p><strong>Delivered:</strong> ${formatDate(order.completedAt)}</p>`
                        : ""
                    }

                </div>
            </article>
        `;
    }).join("");
}


// ========================================
// FILTER BUTTONS
// ========================================

document.addEventListener("click", event => {
    const button = event.target.closest("[data-filter]");

    if (!button) return;

    document.querySelectorAll("[data-filter]").forEach(item => {
        item.classList.remove("active");
    });

    button.classList.add("active");

    renderPendingOrders(button.dataset.filter);
});


// ========================================
// INITIAL DISPLAY
// ========================================

loadCustomRequests();

// Pick up status changes made by the admin
window.addEventListener("focus", loadCustomRequests);
setInterval(loadCustomRequests, 30000);


// ========================================
// REFRESH WHEN ADMIN UPDATES ORDERS
// ========================================

window.addEventListener("storage", event => {
    if (event.key === "notemeOrders") {
        const activeFilter =
            document.querySelector("[data-filter].active")?.dataset.filter || "all";

        renderPendingOrders(activeFilter);
    }
});