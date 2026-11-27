import { $ } from '../lib/dom.js';
import { createPartsTable } from '../lib/parts-table.js';

export default async function init() {
    const table = createPartsTable($('#parts-table'), { perPage: 100 });
    const dateSel = $('#f-date');
    const model = $('#f-model');
    const url = new URL(window.location.href);
    if (url.searchParams.has('date')) dateSel.value = url.searchParams.get('date');
    const apply = () => table.setBase({ date: dateSel.value, model: model.value.trim() || '*' });
    dateSel.addEventListener('change', apply);
    let t = null;
    model.addEventListener('input', () => {
        clearTimeout(t);
        t = setTimeout(apply, 400);
    });
    await apply();
}
