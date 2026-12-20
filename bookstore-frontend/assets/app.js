// Connects every page to the back end (api/index.php).
// Each page sets <body data-page="..." data-role="public|customer|admin">.

const inAdmin = location.pathname.includes('/admin/');
const root = inAdmin ? '../' : '';            // folder that holds login.html
const API_URL = root + '../api/index.php';

// ---------------------------------------------------------------- helpers

// Call the API. Always returns { success, message, data?, errors? }.
async function api(route, { method = 'GET', query = {}, body } = {}) {
    const url = new URL(API_URL, location.href);
    url.searchParams.set('route', route);
    Object.entries(query).forEach(([key, value]) => {
        if (value !== '' && value != null) url.searchParams.set(key, value);
    });

    try {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: body ? { 'Content-Type': 'application/json' } : {},
            body: body ? JSON.stringify(body) : undefined,
        });
        return await response.json();
    } catch (error) {
        return { success: false, message: 'Cannot reach the server. Is it running?' };
    }
}

const $ = (selector, parent = document) => parent.querySelector(selector);
const $$ = (selector, parent = document) => [...parent.querySelectorAll(selector)];

const esc = (value) =>
    String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const money = (n) => Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' EGP';
const dateText = (s) =>
    new Date(String(s).replace(' ', 'T')).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
const stockText = (n) => (n === 0 ? 'Out of stock' : n <= 3 ? `Only ${n} left` : `${n} in stock`);
const cls = (category) => String(category).toLowerCase();
const today = (offsetDays = 0) => {
    const d = new Date(Date.now() + offsetDays * 86400000);
    return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
};

// Show a success or error message (with the list of field errors) inside a form.
function showMessage(form, result) {
    let box = $('[data-message]', form);
    if (!box) {
        box = document.createElement('div');
        box.setAttribute('data-message', '');
        box.setAttribute('role', 'alert');
        form.append(box);
    }
    box.className = result.success ? 'notice' : 'error';
    box.innerHTML = esc(result.message) + (result.errors ? '<ul class="errors">' + result.errors.map((e) => `<li>${esc(e)}</li>`).join('') + '</ul>' : '');
}

// Same idea for a message that is not inside a form.
function flash(element, result) {
    element.hidden = false;
    element.className = result.success ? 'notice' : 'error';
    element.textContent = result.message;
}

async function updateCartCount() {
    const link = $('.cart-link');
    if (!link) return;
    const result = await api('cart');
    link.textContent = `Cart (${result.success ? result.data.item_count : 0})`;
}

// ------------------------------------------------------ forms with data-api

const afterSubmit = {
    'auth/login': (result) => {
        location.href = result.data.role === 'admin' ? 'admin/books.html' : 'books.html';
    },
    'auth/register': async (result, data) => {
        const login = await api('auth/login', { method: 'POST', body: { username: data.username, password: data.password } });
        location.href = login.success ? 'books.html' : 'login.html';
    },
    'orders/checkout': () => { location.href = 'orders.html'; },
    'books/add': () => { location.href = 'books.html'; },
    'books/update': () => { location.href = 'books.html'; },
    'auth/password': (result, data, form) => form.reset(),
};

function formToObject(form) {
    const data = {};
    new FormData(form).forEach((value, key) => {
        if (key.endsWith('[]')) (data[key.slice(0, -2)] ||= []).push(value);
        else data[key] = value;
    });
    return data;
}

$$('form[data-api]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = $('button:not([type="button"])', form);
        button.disabled = true;
        const data = formToObject(form);
        const result = await api(form.dataset.api, { method: 'POST', body: data });
        button.disabled = false;
        showMessage(form, result);
        if (result.success) await afterSubmit[form.dataset.api]?.(result, data, form);
    });
});

// ------------------------------------------------------------- the pages

let user = null;

// Admin book table, used by "Books" and "Edit a book".
function bookTable() {
    const form = $('form[role="search"]');
    const rows = $('[data-rows]');

    async function load() {
        const result = await api('books/search', { query: { q: form.elements.q.value.trim(), category: form.elements.category.value } });
        if (!result.success) {
            rows.innerHTML = `<tr><td colspan="7" class="error">${esc(result.message)}</td></tr>`;
            return;
        }
        rows.innerHTML = result.data.length
            ? result.data.map((b) => `
                <tr>
                    <th scope="row"><div class="book-cell"><span class="mini small ${cls(b.category)}"></span>${esc(b.title)}</div></th>
                    <td>${esc(b.isbn)}</td>
                    <td>${esc(b.category)}</td>
                    <td>${money(b.selling_price)}</td>
                    <td>${b.quantity_in_stock < b.threshold ? `<span class="low">${b.quantity_in_stock}, below minimum</span>` : b.quantity_in_stock}</td>
                    <td>${b.threshold}</td>
                    <td class="end"><a aria-label="Edit ${esc(b.title)}" class="button outline" href="edit_book.html?isbn=${encodeURIComponent(b.isbn)}">Edit</a></td>
                </tr>`).join('')
            : '<tr><td colspan="7">No books match your search.</td></tr>';
    }

    form.addEventListener('submit', (event) => { event.preventDefault(); load(); });
    load();
}

// Fill the publisher drop-down of the add / edit forms.
async function fillPublishers() {
    const select = $('[data-publishers]');
    const result = await api('publishers');
    if (result.success) select.innerHTML = result.data.map((p) => `<option value="${p.publisher_id}">${esc(p.name)}</option>`).join('');
}

// "Add another author" button (also used to fill the edit form).
function addAuthor(value = '') {
    const authors = $$('[data-author]');
    const copy = authors[0].cloneNode(true);
    const input = $('input', copy);
    $('span', copy).textContent = `Author ${authors.length + 1}`;
    input.value = value;
    input.required = false;
    $('[data-add-author]').parentElement.before(copy);
    return input;
}
$('[data-add-author]')?.addEventListener('click', () => addAuthor().focus());

// Add a book: show the spine while typing.
const previewSpine = $('[data-spine]');
if (previewSpine) {
    const title = $('[data-preview="title"]');
    const category = $('[data-preview="category"]');
    const draw = () => {
        previewSpine.className = `spine ${cls(category.value)} ${title.value.length > 18 ? 'long' : ''}`;
        previewSpine.firstElementChild.textContent = title.value || 'Untitled';
    };
    title.addEventListener('input', draw);
    category.addEventListener('change', draw);
    draw();
}

const pages = {
    // ---------------------------------------------------------- customer
    books() {
        const panel = $('.details');
        const empty = $('[data-empty]');
        const shelves = $('.shelves');
        const input = $('[data-search] input');
        const feedback = $('[data-feedback]');
        let category = '';
        let books = [];
        let current = null;

        function open(book) {
            current = book;
            const fields = {
                category: book.category, title: book.title, authors: book.authors.join(', '),
                price: money(book.selling_price), availability: stockText(book.quantity_in_stock),
                publisher: book.publisher_name, year: book.publication_year, isbn: book.isbn,
            };
            $$('[data-field]', panel).forEach((el) => { el.textContent = fields[el.dataset.field]; });
            $('[data-field="availability"]', panel).className = book.quantity_in_stock <= 3 ? 'low' : 'good';
            $('[data-buy]', panel).hidden = book.quantity_in_stock === 0;
            $('[data-sold-out]', panel).hidden = book.quantity_in_stock > 0;
            feedback.hidden = true;
            $('.spine[aria-current]')?.removeAttribute('aria-current');
            $(`.spine[data-isbn="${book.isbn}"]`)?.setAttribute('aria-current', 'true');
        }

        async function load() {
            const result = await api('books/search', { query: { q: input.value.trim(), category } });
            $$('.shelf', shelves).forEach((shelf) => shelf.remove());
            books = result.success ? result.data : [];
            empty.textContent = result.success ? 'No books match. Try another title or category.' : result.message;
            empty.hidden = books.length > 0;
            panel.hidden = books.length === 0;
            for (let i = 0; i < books.length; i += 8) {
                const shelf = document.createElement('div');
                shelf.className = 'shelf';
                shelf.innerHTML = '<div class="spines">' + books.slice(i, i + 8).map((b) =>
                    `<a class="spine ${cls(b.category)}${b.title.length > 18 ? ' long' : ''}" data-isbn="${esc(b.isbn)}" href="#details"><span>${esc(b.title)}</span></a>`
                ).join('') + '</div><span class="board"></span>';
                empty.before(shelf);
            }
            if (books.length) open(books[0]);
        }

        shelves.addEventListener('click', (event) => {
            const spine = event.target.closest('.spine');
            if (!spine) return;
            event.preventDefault();
            open(books.find((b) => b.isbn === spine.dataset.isbn));
            if (matchMedia('(max-width: 1000px)').matches) panel.scrollIntoView();
        });

        let timer;
        input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(load, 250); });
        $('[data-search]').addEventListener('submit', (event) => { event.preventDefault(); load(); });
        $$('[data-category]').forEach((link) => link.addEventListener('click', (event) => {
            event.preventDefault();
            category = link.dataset.category;
            $$('[data-category]').forEach((other) => other.removeAttribute('aria-current'));
            link.setAttribute('aria-current', 'true');
            load();
        }));

        $('[data-buy]').addEventListener('submit', async (event) => {
            event.preventDefault();
            const result = await api('cart/add', { method: 'POST', body: { isbn: current.isbn, quantity: 1 } });
            flash(feedback, result);
            updateCartCount();
        });

        load();
    },

    async cart() {
        const rows = $('[data-rows]');
        const feedback = $('[data-feedback]');

        async function load() {
            const result = await api('cart');
            if (!result.success) { flash(feedback, result); return; }
            const cart = result.data;
            rows.innerHTML = cart.items.length
                ? cart.items.map((i) => `
                    <tr>
                        <th scope="row"><div class="book-cell"><span class="mini ${cls(i.category)}"></span><div><strong>${esc(i.title)}</strong><small>${esc(i.isbn)}</small></div></div></th>
                        <td>${money(i.unit_price)}</td>
                        <td>
                            <button aria-label="One copy less" class="text-button" data-set="${esc(i.isbn)}" data-qty="${i.quantity - 1}">−</button>
                            ${i.quantity}
                            <button aria-label="One copy more" class="text-button" data-set="${esc(i.isbn)}" data-qty="${i.quantity + 1}">+</button>
                        </td>
                        <td>${money(i.line_total)}</td>
                        <td class="end"><button aria-label="Remove ${esc(i.title)}" class="text-button" data-remove="${esc(i.isbn)}">Remove</button></td>
                    </tr>`).join('')
                : '<tr><td colspan="5">Your cart is empty. <a class="gold" href="books.html">Find a book</a></td></tr>';
            $('[data-count]').textContent = cart.item_count;
            $('[data-total]').textContent = money(cart.total);
            $('[data-checkout]').hidden = cart.items.length === 0;
            updateCartCount();
        }

        rows.addEventListener('click', async (event) => {
            const button = event.target.closest('button');
            if (!button) return;
            const result = button.dataset.remove
                ? await api('cart/remove', { method: 'POST', body: { isbn: button.dataset.remove } })
                : await api('cart/update', { method: 'POST', body: { isbn: button.dataset.set, quantity: button.dataset.qty } });
            if (result.success) feedback.hidden = true; else flash(feedback, result);
            load();
        });

        load();
    },

    async checkout() {
        const result = await api('cart');
        if (!result.success || result.data.items.length === 0) { location.href = 'cart.html'; return; }
        $('[data-lines]').innerHTML = result.data.items.map((i) =>
            `<p class="row"><span>${esc(i.title)} × ${i.quantity}</span><span>${money(i.line_total)}</span></p>`).join('');
        $('[data-total]').textContent = money(result.data.total);
        $('[data-pay]').textContent = `Pay ${money(result.data.total)}`;
        $('[data-address]').textContent = user.shipping_address;
    },

    async orders() {
        const main = $('[data-orders]');
        const result = await api('orders');
        if (!result.success) { main.innerHTML = `<p class="error">${esc(result.message)}</p>`; return; }
        main.innerHTML = result.data.length
            ? result.data.map((o) => `
                <section>
                    <h2>Order ${o.order_no} <small>${dateText(o.order_date)}</small></h2>
                    <div class="table-box">
                        <table>
                            <thead><tr><th>Book</th><th>ISBN</th><th>Copies</th><th class="end">Price</th><th class="end">Total</th></tr></thead>
                            <tbody>${o.items.map((i) => `
                                <tr>
                                    <th scope="row"><div class="book-cell"><span class="mini ${cls(i.category)}"></span><div><strong>${esc(i.title)}</strong></div></div></th>
                                    <td>${esc(i.isbn)}</td><td>${i.quantity}</td>
                                    <td class="end">${money(i.unit_price)}</td><td class="end">${money(i.line_total)}</td>
                                </tr>`).join('')}</tbody>
                            <tfoot><tr><td colspan="4">Order total</td><td class="end">${money(o.total_price)}</td></tr></tfoot>
                        </table>
                    </div>
                </section>`).join('')
            : '<p class="empty">No orders yet. <a class="gold" href="books.html">Find your first book</a></p>';
    },

    profile() {
        const form = $('[data-api="auth/profile"]');
        ['first_name', 'last_name', 'email_address', 'phone_number', 'shipping_address'].forEach((name) => {
            form.elements[name].value = user[name] ?? '';
        });
    },

    // ------------------------------------------------------------- admin
    adminBooks() { bookTable(); },

    async addBook() { await fillPublishers(); },

    async editBook() {
        bookTable();
        await fillPublishers();
        const isbn = new URLSearchParams(location.search).get('isbn');
        if (!isbn) return;
        const result = await api('books/get', { query: { isbn } });
        if (!result.success) return;
        const form = $('[data-edit-form]');
        const book = result.data;
        Object.entries({
            title: book.title, isbn: book.isbn, publisher_id: book.publisher_id, category: book.category,
            publication_year: book.publication_year, selling_price: book.selling_price,
            quantity_in_stock: book.quantity_in_stock, threshold: book.threshold,
        }).forEach(([name, value]) => { form.elements[name].value = value; });
        $('[data-author] input').value = book.authors[0] ?? '';
        book.authors.slice(1).forEach((name) => { addAuthor(name); });
        $('[data-edit-title]').textContent = `Edit ${book.title}`;
        form.hidden = false;
        form.scrollIntoView();
    },

    adminOrders() {
        const rows = $('[data-rows]');
        const feedback = $('[data-feedback]');

        async function load() {
            const result = await api('publisher-orders');
            if (!result.success) { flash(feedback, result); return; }
            rows.innerHTML = result.data.length
                ? result.data.map((o) => `
                    <tr>
                        <th scope="row">${o.order_id}</th>
                        <td>${esc(o.title)}</td><td>${esc(o.isbn)}</td><td>${esc(o.publisher_name)}</td>
                        <td>${o.quantity}</td><td>${dateText(o.order_date)}</td>
                        <td class="end">${o.status === 'Pending'
                            ? `<button aria-label="Confirm order ${o.order_id}" class="button outline" data-confirm="${o.order_id}">Confirm</button>`
                            : '<span class="good">Confirmed</span>'}</td>
                    </tr>`).join('')
                : '<tr><td colspan="7">No publisher orders yet.</td></tr>';
        }

        rows.addEventListener('click', async (event) => {
            const button = event.target.closest('[data-confirm]');
            if (!button) return;
            button.disabled = true;
            flash(feedback, await api('publisher-orders/confirm', { method: 'POST', body: { order_id: button.dataset.confirm } }));
            load();
        });

        load();
    },

    async reports() {
        const form = $('form.reports');
        form.addEventListener('submit', (event) => event.preventDefault());

        // 6a. Total sales
        const from = form.elements.from;
        const to = form.elements.to;
        from.value = today(-30);
        to.value = today();
        from.max = to.max = today();
        async function sales() {
            const result = await api('reports/sales', { query: { start: from.value, end: to.value } });
            $('[data-books]').textContent = result.success ? result.data.total_books_sold : '0';
            $('[data-sales]').textContent = result.success ? money(result.data.total_sales_price) : '0 EGP';
            if (!result.success) alert(result.message);
        }
        $('.sales button').addEventListener('click', (event) => { event.preventDefault(); sales(); });
        sales();

        // 6b. Top 5 customers
        const customers = await api('reports/top-customers');
        const max = Math.max(...customers.data.map((c) => c.total_purchases), 1);
        $('[data-customers]').innerHTML = customers.data.length
            ? customers.data.map((c) => `
                <li>
                    <span class="row"><span>${esc(c.name)}</span><strong>${money(c.total_purchases)}</strong></span>
                    <span class="bar" style="width: ${Math.round((c.total_purchases / max) * 100)}%"></span>
                </li>`).join('')
            : '<li class="muted">No purchases in the last 3 months.</li>';

        // 6c. Top 3 books of a category
        const category = form.elements.category;
        async function topBooks() {
            const result = await api('reports/top-books', { query: { category: category.value } });
            const top = result.success ? result.data : [];
            const most = Math.max(...top.map((b) => b.copies_sold), 1);
            $('[data-columns]').innerHTML = top.map((b) =>
                `<div><strong>${b.copies_sold} sold</strong> <span class="column ${cls(category.value)}" style="height: ${Math.round((b.copies_sold / most) * 170)}px"></span></div>`).join('');
            $('[data-names]').innerHTML = top.length ? top.map((b) => `<li>${esc(b.title)}</li>`).join('') : '<li>No sales in this category yet</li>';
        }
        category.addEventListener('change', topBooks);
        topBooks();

        // 6d. Times a book was ordered from its publisher
        const select = form.elements.isbn;
        const books = await api('books/search');
        select.innerHTML = books.data.map((b) => `<option value="${esc(b.isbn)}">${esc(b.title)}</option>`).join('');
        async function timesOrdered() {
            const result = await api('reports/book-orders', { query: { isbn: select.value } });
            $('[data-times]').textContent = result.success ? result.data.times_ordered : '0';
        }
        select.addEventListener('change', timesOrdered);
        timesOrdered();

        // 6e. Pending publisher orders
        const pending = await api('reports/pending-orders');
        $('[data-pending]').innerHTML = pending.data.length
            ? pending.data.map((o) => `<tr><th scope="row">${o.order_id}</th><td>${esc(o.isbn)}</td><td>${o.quantity}</td><td>${dateText(o.order_date)}</td></tr>`).join('')
            : '<tr><td colspan="4">No pending orders.</td></tr>';
    },
};

// ------------------------------------------------------------------ start

(async function start() {
    const role = document.body.dataset.role;

    if (role === 'customer' || role === 'admin') {
        const me = await api('auth/me');
        if (!me.success) { location.href = root + 'login.html'; return; }
        user = me.data;
        if (role === 'admin' && user.role !== 'admin') { location.href = root + 'books.html'; return; }
        if (role === 'customer' && user.role === 'admin') { location.href = 'admin/books.html'; return; }
    }

    $$('[data-logout]').forEach((link) => link.addEventListener('click', async (event) => {
        event.preventDefault();
        await api('auth/logout', { method: 'POST', body: {} });
        location.href = root + 'login.html';
    }));

    if (role === 'customer') updateCartCount();
    pages[document.body.dataset.page]?.();
})();
