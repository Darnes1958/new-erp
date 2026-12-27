<script data-sales-detail-column-script>
    (function () {
        if (window.adjustSalesDetailColumns) {
            return;
        }

        const narrowed = ['رقم الفاتورة', 'التاريخ', 'الزبون', 'الإجمالي', 'المتبقي'];
        const required = [...narrowed, 'المدفوع', 'ملاحظات'];

        window.adjustSalesDetailColumns = function (table, preserveWidth = false) {
            if (! table || ! table.tHead || ! table.tHead.rows.length) {
                return;
            }

            table.querySelectorAll(':scope > colgroup[data-sales-detail-columns]').forEach(group => group.remove());
            table.classList.remove('sales-detail-adjusted');

            if (preserveWidth) {
                table.style.minWidth = '';
            }

            const headers = Array.from(table.tHead.rows[0].cells);
            const labels = headers.map(header => header.textContent.trim());

            if (! required.every(label => labels.includes(label))) {
                return;
            }

            const original = headers.map(header => header.getBoundingClientRect().width);
            const total = original.reduce((sum, width) => sum + width, 0);

            if (! total || original.some(width => width <= 0)) {
                return;
            }

            let freed = 0;
            const widths = original.map((width, index) => {
                if (! narrowed.includes(labels[index])) {
                    return width;
                }

                const reduction = width * 0.1;
                freed += reduction;

                return width - reduction;
            });

            widths[labels.indexOf('ملاحظات')] += freed;

            const group = document.createElement('colgroup');
            group.setAttribute('data-sales-detail-columns', '');

            widths.forEach(width => {
                const column = document.createElement('col');
                column.style.width = `${width / total * 100}%`;
                group.appendChild(column);
            });

            if (preserveWidth && table.parentElement && table.getBoundingClientRect().width > table.parentElement.clientWidth + 1) {
                table.style.minWidth = `${table.getBoundingClientRect().width}px`;
            }

            table.prepend(group);
            table.classList.add('sales-detail-adjusted');
        };
    })();
</script>
