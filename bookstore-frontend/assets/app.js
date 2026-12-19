// The pages are plain HTML with sample data. This file adds the interactions.

// Demo forms: go to the next page without sending anything.
// Remove "data-demo" from a form when it is connected to the back end.
document.querySelectorAll('form[data-demo]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        location.href = form.getAttribute('action');
    });
});

// Books page: clicking a spine fills the details panel.
const panel = document.querySelector('.details');
const spines = [...document.querySelectorAll('.spine[data-book]')];

function openBook(spine) {
    const book = JSON.parse(spine.dataset.book);
    panel.querySelectorAll('[data-field]').forEach((element) => {
        element.textContent = book[element.dataset.field];
    });
    panel.querySelector('[data-field="availability"]').className = book.stock <= 3 ? 'low' : 'good';
    panel.querySelector('[data-buy]').hidden = book.stock === 0;
    panel.querySelector('[data-sold-out]').hidden = book.stock > 0;
    document.querySelector('.spine[aria-current]')?.removeAttribute('aria-current');
    spine.setAttribute('aria-current', 'true');
}

spines.forEach((spine) => {
    spine.addEventListener('click', (event) => {
        event.preventDefault();
        openBook(spine);
        if (matchMedia('(max-width: 1000px)').matches) panel.scrollIntoView();
    });
});

// Books page: search and categories.
const search = document.querySelector('[data-search]');
if (search) {
    const input = search.querySelector('input');
    const categories = document.querySelectorAll('[data-category]');
    let category = '';

    const filter = () => {
        const words = input.value.trim().toLowerCase();
        const found = spines.filter((spine) => {
            const book = JSON.parse(spine.dataset.book);
            const text = [book.title, book.isbn, book.authors, book.publisher].join(' ').toLowerCase();
            const match = (!category || book.category === category) && text.includes(words);
            spine.hidden = !match;
            return match;
        });
        document.querySelectorAll('.shelf').forEach((shelf) => {
            shelf.hidden = !shelf.querySelector('.spine:not([hidden])');
        });
        document.querySelector('[data-empty]').hidden = found.length > 0;
        panel.hidden = found.length === 0;
        if (found.length && !found.some((spine) => spine.hasAttribute('aria-current'))) openBook(found[0]);
    };

    input.addEventListener('input', filter);
    search.addEventListener('submit', (event) => {
        event.preventDefault();
        filter();
    });
    categories.forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            category = link.dataset.category;
            categories.forEach((other) => other.removeAttribute('aria-current'));
            link.setAttribute('aria-current', 'true');
            filter();
        });
    });
}

// Book form: add a field for each extra author.
document.querySelector('[data-add-author]')?.addEventListener('click', (event) => {
    const authors = document.querySelectorAll('[data-author]');
    const copy = authors[0].cloneNode(true);
    const input = copy.querySelector('input');
    copy.querySelector('span').textContent = `Author ${authors.length + 1}`;
    input.value = '';
    input.required = false;
    event.target.parentElement.before(copy);
    input.focus();
});

// Add a book: show the spine while typing.
const spine = document.querySelector('[data-spine]');
if (spine) {
    const title = document.querySelector('[data-preview="title"]');
    const category = document.querySelector('[data-preview="category"]');
    const draw = () => {
        spine.className = `spine ${category.value.toLowerCase()} ${title.value.length > 18 ? 'long' : ''}`;
        spine.firstElementChild.textContent = title.value || 'Untitled';
    };
    title.addEventListener('input', draw);
    category.addEventListener('change', draw);
    draw();
}
