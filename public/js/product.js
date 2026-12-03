const form      = document.getElementById('buy-form');
const priceEl   = document.getElementById('price');
const stockEl   = document.getElementById('stock-note');
const qty       = document.getElementById('qty');
const addBtn    = document.getElementById('add-btn');
const mainImage = document.getElementById('main-image');
const prevBtn   = document.getElementById('prev-btn');
const nextBtn   = document.getElementById('next-btn');
const countEl   = document.getElementById('gallery-count');

const basePrice   = parseFloat(priceEl.dataset.base);
const baseImage   = mainImage.dataset.base;
const productName = mainImage.dataset.name;
const extras      = JSON.parse(mainImage.dataset.extras || '[]');
const money = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' });

/* ---------- Photo gallery ---------- */

const keepBaseFirst = mainImage.dataset.keepBase === '1';
let firstImage      = mainImage.dataset.start;
let optionImage     = mainImage.dataset.optionImage || '';
let index           = 0;

function slides() {
    if (keepBaseFirst) {
        // Slide 1 stays the projector; Slide 2 is the chosen screen size (if set), followed by extras
        const list = [baseImage];
        if (optionImage) {
            list.push(optionImage);
        }
        return list.concat(extras);
    }
    // Default behavior (ex: CineMotion seats): chosen option photo becomes Slide 1
    return [firstImage].concat(extras);
}

function showSlide() {
    const list = slides();
    if (index >= list.length) {
        index = 0;
    }
    mainImage.src = 'images/products/' + list[index];
    mainImage.alt = productName + ' (photo ' + (index + 1) + ' of ' + list.length + ')';
    if (countEl) {
        countEl.textContent = (index + 1) + ' / ' + list.length;
    }
}

function step(direction) {
    const total = slides().length;
    index = (index + direction + total) % total;
    showSlide();
}

if (prevBtn && nextBtn) {
    prevBtn.addEventListener('click', function () { step(-1); });
    nextBtn.addEventListener('click', function () { step(1); });
}

/* ---------- Stock ---------- */

function showStock(stock) {
    if (stock > 0) {
        stockEl.textContent = 'In stock: ' + stock;
        qty.max = stock;
        if (Number(qty.value) > stock) {
            qty.value = stock;
        }
        qty.disabled = false;
        addBtn.disabled = false;
    } else {
        stockEl.textContent = 'Out of stock';
        qty.disabled = true;
        addBtn.disabled = true;
    }
}

/* ---------- Option picker ---------- */

function refresh() {
    const chosen = form.querySelector('input[name="option_id"]:checked');
    if (!chosen) {
        return;
    }
    const adjustment = parseFloat(chosen.dataset.adjustment);
    priceEl.textContent = money.format(basePrice + adjustment);
    showStock(parseInt(chosen.dataset.stock, 10));

    optionImage = chosen.dataset.image || '';
    if (keepBaseFirst) {
        // Keep the projector on Slide 1; if the user is already viewing Slide 2, show the new screen immediately
        if (index === 1 && optionImage) {
            showSlide();
        } else {
            index = 0;
            showSlide();
        }
    } else {
        firstImage = optionImage || baseImage;
        index = 0;
        showSlide();
    }
}

form.querySelectorAll('input[name="option_id"]').forEach(function (radio) {
    radio.addEventListener('change', refresh);
});

showSlide();