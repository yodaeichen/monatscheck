'use strict';
for (const f of document.querySelectorAll('form[data-frage]')) f.addEventListener('submit', e => { if (!confirm(f.dataset.frage)) e.preventDefault(); });
for (const c of document.querySelectorAll('.code')) { const q = qrcode(0, 'M'); q.addData(c.dataset.url); q.make(); c.insertAdjacentHTML('afterbegin', q.createSvgTag({ scalable: true, margin: 2 })); }
for (const b of document.querySelectorAll('[data-alle]')) b.onclick = () => { for (const c of document.querySelectorAll('input[name$="[an]"]')) c.checked = !!b.dataset.alle; };
for (const b of document.querySelectorAll('[data-pin]')) b.onclick = () => { b.previousElementSibling.value = String(crypto.getRandomValues(new Uint32Array(1))[0] % 900000 + 100000); const w = b.closest('td').querySelector('input[type=checkbox]'); if (w) w.checked = false; };
document.getElementById('drucken')?.addEventListener('click', () => print());
const art = document.querySelector('select[name=mail_art]');
if (art) { const z = () => { for (const d of document.querySelectorAll('[data-nur]')) d.hidden = d.dataset.nur !== art.value; }; art.onchange = z; z(); }
