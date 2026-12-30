// tables.js: writes each column heading into the cells below it, as data-label.
// On a phone, style.css hides the headings of a table-stack table and shows these labels instead.

const stackTables = document.querySelectorAll('.table-stack');

stackTables.forEach(function (table) {
    const headings = table.querySelectorAll('thead th');
    const rows = table.querySelectorAll('tbody tr');

    rows.forEach(function (row) {
        // row.children are the cells of this row, in the same order as the headings
        for (let i = 0; i < row.children.length; i++) {
            if (headings[i] !== undefined) {
                row.children[i].dataset.label = headings[i].textContent.trim();
            }
        }
    });
});
