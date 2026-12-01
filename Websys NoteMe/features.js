
// ========================================
// NOTEME SHARED JAVASCRIPT
// ========================================

const $ = id => document.getElementById(id);

const peso = amount =>
    "₱" + Number(amount || 0).toLocaleString("en-PH");

const load = (key, defaultValue = []) => {
    try {
        return JSON.parse(localStorage.getItem(key)) ?? defaultValue;
    } catch (error) {
        return defaultValue;
    }
};

const store = (key, value) => {
    localStorage.setItem(key, JSON.stringify(value));
};

const createId = () =>
    "NM-" + Date.now() + "-" + Math.floor(Math.random() * 1000);

// Makes user-typed text safe to place inside HTML
const escapeText = value => String(value ?? "").replace(/[&<>"']/g, c => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;"
})[c]);


// ========================================
// HAMBURGER MENU
// ========================================

document.addEventListener("DOMContentLoaded", function () {

    const menuToggle = $("menuToggle");
    const mainNav = $("mainNav");

    if (!menuToggle || !mainNav) return;

    function openMenu() {
        mainNav.classList.add("open");
        menuToggle.classList.add("active");
        menuToggle.setAttribute("aria-expanded", "true");
    }

    function closeMenu() {
        mainNav.classList.remove("open");
        menuToggle.classList.remove("active");
        menuToggle.setAttribute("aria-expanded", "false");
    }

    menuToggle.addEventListener("click", function (event) {
        event.stopPropagation();

        if (mainNav.classList.contains("open")) {
            closeMenu();
        } else {
            openMenu();
        }
    });

    mainNav.addEventListener("click", function (event) {
        event.stopPropagation();
    });

    document.addEventListener("click", function () {
        closeMenu();
    });

    mainNav.querySelectorAll("a").forEach(function (link) {
        link.addEventListener("click", closeMenu);
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") {
            closeMenu();
        }
    });

});


// ========================================
// PRODUCTS (loaded from MySQL through products.php)
// ========================================

// Filled by loadStoreProducts(); every product the store sells is in here.
const products = [];

// Categories that have their own group on the Product Overview page.
// Every other category appears in the "Digital Products" grid.
const COLLECTION_GROUPS = {
    "University Series": "collection-university-series",
    "Color Combinations": "collection-color-combinations",
    "Game Series": "collection-game-series",
    "Customized Templates": "collection-customized-templates"
};

const COVER_COLORS = ["", "yellow", "peach", "mint"];

function collectionCardHTML(product) {
    return `
        <article class="card collection-card">

            <div class="collection-art">
                <img
                    src="${escapeText(product.image_path || "")}"
                    alt="${escapeText(product.name)}"
                    loading="lazy"
                    decoding="async">
            </div>

            <div class="card-body">

                <h3>${escapeText(product.name)}</h3>

                <p class="muted">${escapeText(product.description)}</p>

                <div class="price">${peso(product.price)}</div>

                <div class="card-actions">
                    <button type="button" data-overview="${escapeText(product.id)}">View Details</button>
                    <button type="button" data-cart="${escapeText(product.id)}">Add to Cart +</button>
                </div>

            </div>

        </article>
    `;
}

function digitalCardHTML(product, index) {
    const color = COVER_COLORS[index % COVER_COLORS.length];

    const art = product.image_path
        ? `<img src="${escapeText(product.image_path)}" alt="${escapeText(product.name)}" loading="lazy" decoding="async">`
        : `<div class="cover ${color}">
               <small>NOTEME DIGITAL EDIT</small>
               <strong>${escapeText(product.name)}</strong>
               <span>Digital Template</span>
           </div>`;

    return `
        <article class="card">

            <div class="product-art ${color}">${art}</div>

            <div class="card-body">

                <h3>${escapeText(product.name)}</h3>

                <p class="muted">${escapeText(product.description)}</p>

                <div class="price">${peso(product.price)}</div>

                <div class="card-actions">
                    <button type="button" data-overview="${escapeText(product.id)}">View Details</button>
                    <button type="button" data-cart="${escapeText(product.id)}">Add to Cart +</button>
                </div>

            </div>

        </article>
    `;
}

async function loadStoreProducts() {

    try {

        const response = await fetch("products.php");
        const data = await response.json();

        if (!response.ok || !data.ok || !Array.isArray(data.products)) {
            throw new Error(data.message || "Could not load products.");
        }

        products.length = 0;

        data.products.forEach(product => {
            products.push({
                id: product.product_code,
                name: product.name,
                description: product.description || "",
                price: Number(product.price),
                category: product.category || "",
                image_path: product.image_path || ""
            });
        });

        // Collection groups (University Series, Color Combinations, ...)
        let collectionTotal = 0;

        Object.entries(COLLECTION_GROUPS).forEach(([category, groupId]) => {

            const grid = document.querySelector("#" + groupId + " .collection-grid");
            if (!grid) return;

            const items = products.filter(product => product.category === category);
            collectionTotal += items.length;

            grid.innerHTML = items.map(collectionCardHTML).join("");

            const group = document.getElementById(groupId);
            if (group) group.hidden = items.length === 0;

        });

        const collectionCount = document.getElementById("collectionCount");
        if (collectionCount) {
            collectionCount.textContent = collectionTotal + " DESIGNS";
        }

        // Everything else: the general digital products grid
        const digitalGrid = document.getElementById("products");

        if (digitalGrid) {

            const items = products.filter(
                product => !Object.prototype.hasOwnProperty.call(COLLECTION_GROUPS, product.category)
            );

            digitalGrid.innerHTML = items.length
                ? items.map(digitalCardHTML).join("")
                : '<p class="muted">No digital products are available right now.</p>';

            const digitalCount = document.getElementById("digitalCount");
            if (digitalCount) {
                digitalCount.textContent = items.length + " PRODUCTS";
            }
        }

    } catch (error) {

        console.error("Product loading error:", error);

        const digitalGrid = document.getElementById("products");
        if (digitalGrid) {
            digitalGrid.innerHTML =
                '<p class="muted">Could not load products. Make sure Apache and MySQL are running.</p>';
        }

    }
}

// Load products on the product overview page
if ($("collection") || $("products")) {
    loadStoreProducts();
}



// ========================================
// SHOPPING CART
// ========================================


async function addCart(id) {

    if (!window.notemeRequireAccount || !window.notemeRequireAccount()) return;

    const product = products.find(item => item.id === id);
    const productName = product ? product.name : "The product";

    try {
        const response = await fetch("cart.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                action: "add",
                product_code: id,
                quantity: 1
            })
        });

        const data = await response.json();

        if (response.status === 401) {
            alert("Please log in as a customer.");
            return;
        }

        if (!response.ok || !data.ok) {
            throw new Error(data.message || "Could not add product.");
        }

        await updateCartCount();

        alert(productName + " has been added to your cart!");

    } catch (error) {
        console.error("Add to cart error:", error);
        alert(error.message || "Something went wrong. Please try again.");
    }
}



// ========================================
// CART COUNT
// ========================================


async function updateCartCount() {

    const cartCountElements = document.querySelectorAll(".cart-count");

    if (!cartCountElements.length) return;

    // Count customization items stored locally
    const customCount = load("notemeCart", [])
        .filter(item => item.type === "customization")
        .reduce((total, item) => total + Number(item.qty || 1), 0);

    let productCount = 0;

    try {
        const response = await fetch("cart.php");

        // 401 just means nobody is logged in: the database cart is empty
        if (response.status !== 401) {
            const data = await response.json();

            if (!response.ok || !data.ok) {
                throw new Error(data.message || "Could not load cart.");
            }

            productCount = Number(data.total_items || 0);
        }

    } catch (error) {
        console.error("Cart count error:", error);
    }

    cartCountElements.forEach(element => {
        element.textContent = productCount + customCount;
    });
}


// ========================================
// PRODUCT DETAILS AND CART BUTTONS
// ========================================

document.addEventListener("click", async function (event) {

    const overviewButton = event.target.closest("[data-overview]");
    const cartButton = event.target.closest("[data-cart]");
    const removeButton = event.target.closest("[data-remove]");
    const quantityButton = event.target.closest("[data-quantity-action]");
    
    if (overviewButton) {

        const id = overviewButton.dataset.overview;
        const product = products.find(item => item.id === id);

        if (!product) return;

        const detailContent = $("detailContent");
        const detailModal = $("detailModal");

        if (detailContent && detailModal) {

            detailContent.innerHTML = `
                <span class="eyebrow">NOTEME PRODUCT</span>

                <h2 class="section-title">${escapeText(product.name)}</h2>

                <p class="muted">${escapeText(product.description)}</p>

                <div class="price">${peso(product.price)}</div>

                <button
                    type="button"
                    class="btn btn-primary"
                    data-cart="${escapeText(product.id)}">
                    Add to Cart +
                </button>
            `;

            detailModal.classList.add("open");
        }
    }

    if (cartButton) {
        addCart(cartButton.dataset.cart);
    }

    if (quantityButton) {

    const productCode = quantityButton.dataset.quantityId;
    const action = quantityButton.dataset.quantityAction;

    try {
        const cartResponse = await fetch("cart.php");
        const cartData = await cartResponse.json();

        if (!cartResponse.ok || !cartData.ok) {
            throw new Error(cartData.message || "Could not load cart.");
        }

        const item = cartData.items.find(
            product => product.product_code === productCode
        );

        if (!item) {
            throw new Error("Product not found in cart.");
        }

        let newQuantity = Number(item.quantity);

        if (action === "increase") {
            newQuantity++;
        } else if (action === "decrease") {
            newQuantity--;
        }

        if (newQuantity < 1 || newQuantity > 99) return;

        const response = await fetch("cart.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify({
                action: "update",
                product_code: productCode,
                quantity: newQuantity
            })
        });

        const data = await response.json();

        if (!response.ok || !data.ok) {
            throw new Error(data.message || "Could not update quantity.");
        }

        await renderCheckout();
        await updateCartCount();

    } catch (error) {
        console.error("Quantity update error:", error);
        alert(error.message || "Could not update quantity.");
    }
}
    
if (removeButton) {

    const id = removeButton.dataset.remove;
    const type = removeButton.dataset.removeType;

    removeButton.disabled = true;

    try {

        if (type === "customization") {

            const cart = load("notemeCart", [])
                .filter(item => item.id !== id);

            store("notemeCart", cart);

        } else if (type === "product") {

            const response = await fetch("cart.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json"
                },
                body: JSON.stringify({
                    action: "remove",
                    product_code: id
                })
            });

            const data = await response.json();

            if (!response.ok || !data.ok) {
                throw new Error(data.message || "Could not remove product.");
            }

        }

        await renderCheckout();
        await updateCartCount();

    } catch (error) {

        console.error("Remove cart item error:", error);
        alert(error.message || "Could not remove item.");

        removeButton.disabled = false;
    }
}


});


// ========================================
// CLOSE PRODUCT DETAILS
// ========================================

document.addEventListener("DOMContentLoaded", function () {

    const closeDetail = $("closeDetail");
    const detailModal = $("detailModal");

    if (closeDetail && detailModal) {
        closeDetail.addEventListener("click", function () {
            detailModal.classList.remove("open");
        });
    }

    if (detailModal) {
        detailModal.addEventListener("click", function (event) {
            if (event.target === detailModal) {
                detailModal.classList.remove("open");
            }
        });
    }

});


async function getCheckoutCart() {

    const response = await fetch("cart.php");
    const data = await response.json();

    if (!response.ok || !data.ok) {
        const error = new Error(data.message || "Could not load cart.");
        error.status = response.status;
        throw error;
    }

    const localCart = load("notemeCart", []);

    const customItems = localCart.filter(
        item => item.type === "customization"
    );

    const databaseItems = data.items.map(item => ({
        id: item.product_code,
        name: item.name,
        description: item.description || "Digital product from NoteMe.",
        price: Number(item.price),
        qty: Number(item.quantity),
        type: "product",
        is_available: Number(item.is_available)
    }));

    return [...databaseItems, ...customItems];
}

// ========================================
// CHECKOUT DISPLAY
// ========================================


async function renderCheckout() {

    const checkoutItems = $("checkoutItems");
    const totalElement = $("grandTotal");
    const emptyCart = $("emptyCart");
    const checkoutButton = $("checkoutButton");

    if (!checkoutItems || !totalElement) return;

    try {
        const cart = await getCheckoutCart();

        if (cart.length === 0) {
            checkoutItems.innerHTML = "";
            totalElement.textContent = peso(0);

            if (emptyCart) {
                emptyCart.innerHTML =
                    'Your cart is empty. <a href="product-overview.html">Browse Products</a>';
                emptyCart.hidden = false;
            }
            if (checkoutButton) checkoutButton.disabled = true;

            return;
        }

        if (emptyCart) emptyCart.hidden = true;

        let total = 0;
        let hasUnavailableProduct = false;

        checkoutItems.innerHTML = cart.map(item => {

            const quantity = Number(item.qty || 1);
            const price = Number(item.price || 0);
            const subtotal = price * quantity;

            total += subtotal;

            const isCustom = item.type === "customization";
            const isAvailable = isCustom || item.is_available === 1;

            if (!isAvailable) {
                hasUnavailableProduct = true;
            }

            const description = isCustom
                ? item.description
                : item.description || "Digital product from NoteMe.";

            return `
                <tr>
                    <td>
                        ${escapeText(item.name)}
                        ${isAvailable ? "" : '<br><small class="unavailable-note">No longer available. Please remove it.</small>'}
                    </td>
                    <td>${escapeText(description)}</td>
                    <td>
    ${
        isCustom
            ? quantity
            : `
                <div class="quantity-control">
                    <button
                        type="button"
                        class="quantity-btn"
                        data-quantity-action="decrease"
                        data-quantity-id="${escapeText(item.id)}"
                        ${quantity <= 1 ? "disabled" : ""}>
                        -
                    </button>

                    <span>${quantity}</span>

                    <button
                        type="button"
                        class="quantity-btn"
                        data-quantity-action="increase"
                        data-quantity-id="${escapeText(item.id)}"
                        ${quantity >= 99 ? "disabled" : ""}>
                        +
                    </button>
                </div>
            `
    }
</td>
                    <td>${peso(subtotal)}</td>
                    <td>
                        <button
                            type="button"
                            class="remove-item"
                            data-remove="${escapeText(item.id)}"
                            data-remove-type="${isCustom ? "customization" : "product"}">
                            Remove
                        </button>
                    </td>
                </tr>
            `;

        }).join("");

        totalElement.textContent = peso(total);

        if (checkoutButton) {
            checkoutButton.disabled = hasUnavailableProduct;
        }

    } catch (error) {
        console.error("Checkout display error:", error);

        checkoutItems.innerHTML = "";
        totalElement.textContent = peso(0);

        if (emptyCart) {
            emptyCart.hidden = false;

            if (error.status === 401) {
                emptyCart.innerHTML =
                    'Please <a href="login.html">log in</a> to see your cart and check out.';
            }
        }
        if (checkoutButton) checkoutButton.disabled = true;
    }
}



// ========================================
// PAYMENT MODAL
// ========================================

document.addEventListener("DOMContentLoaded", function () {

    const checkoutButton = $("checkoutButton");
    const paymentModal = $("paymentModal");
    const closePayment = $("closePayment");

    if (checkoutButton && paymentModal) {

        checkoutButton.addEventListener("click", async function () {

            let cart = [];

            try {
                cart = await getCheckoutCart();
            } catch (error) {
                console.error("Checkout cart error:", error);
            }

            if (cart.length === 0) {
                alert("Your cart is empty.");
                return;
            }

            // Prefill the saved name and address from the customer's account
            try {
                const response = await fetch("orders.php?action=summary");
                const data = await response.json();

                if (response.ok && data.ok) {
                    if (!$("customerName").value) {
                        $("customerName").value = data.customer.name || "";
                    }
                    if (!$("customerAddress").value) {
                        $("customerAddress").value = data.customer.address || "";
                    }
                }
            } catch (error) {
                console.error("Checkout summary error:", error);
            }

            paymentModal.classList.add("show");
            document.body.style.overflow = "hidden";

        });

    }

    function closePaymentModal() {

        if (paymentModal) {
            paymentModal.classList.remove("show");
            document.body.style.overflow = "";
        }

    }

    if (closePayment) {
        closePayment.addEventListener("click", closePaymentModal);
    }

    if (paymentModal) {

        paymentModal.addEventListener("click", function (event) {

            if (event.target === paymentModal) {
                closePaymentModal();
            }

        });

    }

    document.addEventListener("keydown", function (event) {

        if (event.key === "Escape") {
            closePaymentModal();
        }

    });

});


// ========================================
// SUBMIT ORDER
// ========================================

document.addEventListener("DOMContentLoaded", function () {

    const paymentForm = $("paymentForm");

    if (!paymentForm) return;

    paymentForm.addEventListener("submit", async function (event) {

        event.preventDefault();

        let cart = [];

        try {
            cart = await getCheckoutCart();
        } catch (error) {
            console.error("Checkout cart error:", error);
        }

        if (cart.length === 0) {
            alert("Your cart is empty.");
            return;
        }

        const customerName = $("customerName").value.trim();
        const customerAddress = $("customerAddress").value.trim();
        const paymentMethod = $("paymentMethod").value;
        const confirmed = $("confirmPayment").checked;

        if (
            !customerName ||
            !customerAddress ||
            !paymentMethod ||
            !confirmed
        ) {
            alert("Please complete all the required information.");
            return;
        }

        const customItems = cart.filter(item => item.type === "customization");
        const productItems = cart.filter(item => item.type !== "customization");
        const submitButton = paymentForm.querySelector('[type="submit"]');
        const orderIds = [];

        submitButton.disabled = true;
        $("paymentStatus").textContent = "";

        // Customization requests are saved in MySQL. If this fails, the cart is kept.
        if (customItems.length) {
            try {
                const response = await fetch("customization.php?action=checkout", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({
                        name: customerName,
                        address: customerAddress,
                        payment: paymentMethod,
                        items: customItems.map(item => ({
                            templateId: item.templateId,
                            paletteId: item.paletteId,
                            customPalette: item.customPalette,
                            instructions: item.instructions
                        }))
                    })
                });

                if (response.status === 401) {
                    sessionStorage.setItem("notemeReturnTo", window.location.href);
                    alert("Please log in to place your order. Your cart is saved.");
                    window.location.assign("login.html");
                    return;
                }

                const data = await response.json().catch(() => ({}));

                if (!response.ok || !data.ok) {
                    throw new Error(data.message);
                }

                orderIds.push(...data.requestIds);

                // Already saved, so remove them from the local cart
                store("notemeCart", cart.filter(item => item.type !== "customization"));

            } catch (error) {
                $("paymentStatus").textContent =
                    error.message || "Could not submit your order. Please try again.";
                submitButton.disabled = false;
                return;
            }
        }

        // Ready-made products are saved in MySQL through orders.php.
        // The server reads the cart and works out the total itself.
        if (productItems.length) {
            try {
                const response = await fetch("orders.php?action=checkout", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({
                        name: customerName,
                        address: customerAddress,
                        payment: paymentMethod
                    })
                });

                if (response.status === 401) {
                    sessionStorage.setItem("notemeReturnTo", window.location.href);
                    alert("Please log in to place your order. Your cart is saved.");
                    window.location.assign("login.html");
                    return;
                }

                const data = await response.json().catch(() => ({}));

                if (!response.ok || !data.ok) {
                    throw new Error(data.message);
                }

                orderIds.push(data.orderId);

            } catch (error) {
                $("paymentStatus").textContent =
                    error.message || "Could not submit your order. Please try again.";
                submitButton.disabled = false;
                renderCheckout();
                updateCartCount();
                return;
            }
        }

        store("notemeCustomer", {
            name: customerName,
            address: customerAddress
        });

        store("notemeCart", []);
        submitButton.disabled = false;

        const paymentStatus = $("paymentStatus");

        if (paymentStatus) {
            paymentStatus.textContent =
                "Your order has been submitted successfully!";
        }

        paymentForm.reset();

        renderCheckout();
        updateCartCount();

        const paymentModal = $("paymentModal");

        if (paymentModal) {
            paymentModal.classList.remove("show");
        }

        document.body.style.overflow = "";

        alert(
            "Thank you for ordering from NoteMe!\n\n" +
            "Order ID: " + orderIds.join(", ") +
            "\nStatus: Pending Admin Confirmation\n\n" +
            "You can follow your order in My Orders."
        );

        window.location.assign("pending-orders.html");

    });

});


// ========================================
// CUSTOMIZATION REQUEST (PHP + MySQL)
// ========================================

document.addEventListener("DOMContentLoaded", function () {

    const customForm = $("customForm");

    if (!customForm) return;

    const grid = $("templateGrid");
    const templateSelect = $("templateName");
    const paletteSelect = $("paletteSelect");
    const customField = $("customPaletteField");
    const status = $("customStatus");
    let palettes = [];

    const esc = value => String(value ?? "").replace(/[&<>"']/g, c => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;"
    })[c]);

    async function api(query, options) {
        const response = await fetch("customization.php?" + query, options);
        const data = await response.json();

        if (!response.ok || !data.ok) {
            const error = new Error(data.message || "Something went wrong.");
            error.status = response.status;
            throw error;
        }

        return data;
    }

    // Template details and price for the current selection
    async function refreshSelection() {

        const templateId = templateSelect.value;
        const paletteId = paletteSelect.value;
        const palette = palettes.find(p => String(p.id) === paletteId);
        const isCustom = Boolean(palette && Number(palette.is_custom));

        customField.hidden = !isCustom;
        customField.style.display = isCustom ? "" : "none";
        $("palette").required = isCustom;

        if (!templateId || !paletteId) return;

        try {
            const [details, quote] = await Promise.all([
                api("action=template&id=" + encodeURIComponent(templateId)),
                api("action=quote&template_id=" + encodeURIComponent(templateId) +
                    "&palette_id=" + encodeURIComponent(paletteId))
            ]);

            // Ignore a slow reply if the selection has changed since
            if (templateSelect.value !== templateId || paletteSelect.value !== paletteId) return;

            $("templateDetails").textContent = details.template.description;
            $("customPrice").textContent = peso(quote.total);
        } catch (error) {
            status.textContent = error.message;
        }
    }

    function renderTemplates(templates) {

        grid.innerHTML = templates.map((item, index) => `
            <article class="card">
                <div class="product-art ${esc(item.color_class)}">
                    <div class="cover ${esc(item.color_class)}">
                        <small>NOTEME ${String(index + 1).padStart(2, "0")}</small>
                        <strong>${esc(item.cover_title).replace(" ", "<br>")}</strong>
                        <span>${esc(item.tagline)}</span>
                    </div>
                </div>
                <div class="card-body">
                    <h3>${esc(item.name)}</h3>
                    <p class="muted">${esc(item.description)}</p>
                    <button type="button" class="btn btn-small choose-template" data-template-id="${esc(item.id)}">
                        Start Customization
                    </button>
                </div>
            </article>
        `).join("");

        templateSelect.innerHTML = templates.map(item =>
            `<option value="${esc(item.id)}">${esc(item.name)}</option>`
        ).join("");
    }

    function renderPalettes() {

        paletteSelect.innerHTML = palettes.map(item => {
            const fee = Number(item.extra_fee);
            return `<option value="${esc(item.id)}">${esc(item.name)}${fee ? " (+" + peso(fee) + ")" : ""}</option>`;
        }).join("");

        $("paletteSwatches").innerHTML = palettes
            .filter(item => !Number(item.is_custom))
            .map(item => `<i class="swatch" title="${esc(item.name)}" data-palette-id="${esc(item.id)}"
                style="background:${esc(String(item.colors).split(",")[0])};cursor:pointer"></i>`)
            .join("");
    }

    // Select a design template
    grid.addEventListener("click", function (event) {
        const button = event.target.closest("[data-template-id]");
        if (!button) return;

        templateSelect.value = button.dataset.templateId;
        refreshSelection();
        templateSelect.scrollIntoView({ behavior: "smooth", block: "center" });
        paletteSelect.focus({ preventScroll: true });
    });

    $("paletteSwatches").addEventListener("click", function (event) {
        const swatch = event.target.closest("[data-palette-id]");
        if (!swatch) return;

        paletteSelect.value = swatch.dataset.paletteId;
        refreshSelection();
    });

    templateSelect.addEventListener("change", refreshSelection);
    paletteSelect.addEventListener("change", refreshSelection);

    // Add the design to the cart, then collect details at checkout
    customForm.addEventListener("submit", async function (event) {

        event.preventDefault();

        const button = customForm.querySelector('[type="submit"]');
        button.disabled = true;
        status.textContent = "";

        try {
            const session = await (await fetch("session.php")).json();

            if (!session.user) {
                sessionStorage.setItem("notemeReturnTo", window.location.href);
                alert("Please sign up or log in before adding items to your cart.");
                window.location.assign("login.html");
                return;
            }

            const templateId = Number(templateSelect.value);
            const paletteId = Number(paletteSelect.value);
            const palette = palettes.find(p => Number(p.id) === paletteId);
            const isCustom = Boolean(Number(palette.is_custom));
            const customPalette = isCustom ? $("palette").value.trim() : "";
            const instructions = $("customNotes").value.trim();

            if (isCustom && !customPalette) {
                status.textContent = "Please type your preferred colors.";
                return;
            }

            const quote = await api("action=quote&template_id=" + templateId +
                "&palette_id=" + paletteId);

            const cart = load("notemeCart", []);

            cart.push({
                id: "custom-" + createId(),
                type: "customization",
                name: "Custom: " + templateSelect.selectedOptions[0].textContent,
                description: "Colors: " + (customPalette || palette.name) +
                    (instructions ? " · Notes: " + instructions : ""),
                price: quote.total,
                qty: 1,
                templateId,
                paletteId,
                customPalette,
                instructions
            });

            store("notemeCart", cart);
            window.location.assign("checkout.html");

        } catch (error) {
            status.textContent = error.message || "Could not add to cart. Please try again.";
        } finally {
            button.disabled = false;
        }

    });

    Promise.all([api("action=templates"), api("action=palettes")])
        .then(([templateData, paletteData]) => {
            palettes = paletteData.palettes;
            renderTemplates(templateData.templates);
            renderPalettes();
            refreshSelection();
        })
        .catch(() => {
            grid.innerHTML = '<p class="muted">Could not load templates. Make sure Apache and MySQL are running.</p>';
        });

});


// ========================================
// CUSTOMER SUPPORT (saved in MySQL through support.php)
// ========================================

document.addEventListener("DOMContentLoaded", function () {

    const contactForm = $("contactForm");

    if (!contactForm) return;

    const statusBox = $("contactStatus");

    // Prefill name and email when the customer is logged in
    fetch("session.php")
        .then(response => response.json())
        .then(data => {
            if (!data.user) return;
            if (!$("contactName").value) $("contactName").value = data.user.name || "";
            if (!$("contactEmail").value) $("contactEmail").value = data.user.email || "";
        })
        .catch(() => {});

    contactForm.addEventListener("submit", async function (event) {

        event.preventDefault();

        const button = contactForm.querySelector('[type="submit"]');
        button.disabled = true;
        statusBox.textContent = "";

        try {

            const response = await fetch("support.php?action=submit", {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                body: JSON.stringify({
                    name: $("contactName").value.trim(),
                    email: $("contactEmail").value.trim(),
                    type: $("inquiryType").value,
                    message: $("inquiryText").value.trim()
                })
            });

            const data = await response.json().catch(() => ({}));

            if (!response.ok || !data.ok) {
                throw new Error(data.message || "Could not send your message. Please try again.");
            }

            statusBox.textContent =
                "Your message has been submitted. Thank you for contacting NoteMe!";
            $("inquiryText").value = "";

        } catch (error) {
            statusBox.textContent = error.message || "Could not send your message. Please try again.";
        } finally {
            button.disabled = false;
        }

    });

});


// ========================================
// INITIALIZE PAGE
// ========================================

document.addEventListener("DOMContentLoaded", function () {
    renderCheckout();
    updateCartCount();
});