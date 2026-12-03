const input = document.getElementById('search-input');
const clearBtn = document.getElementById('search-clear');

// Show the X only when the box has text
function toggleClear() {
    clearBtn.hidden = input.value === '';
}

input.addEventListener('input', toggleClear);

// Clicking the X empties the box and puts the cursor back in it
clearBtn.addEventListener('click', function () {
    input.value = '';
    toggleClear();
    input.focus();
});

toggleClear();