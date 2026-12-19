'use strict';
(() => {
  const $ = i => document.getElementById(i), form = $('formular'), KEY = 'monatscheck-entwurf';
  const punkte = [...document.querySelectorAll('.punkt')];
  const heute = () => { const d = new Date(); return new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 10); };
  // crypto.randomUUID gibt es nur über HTTPS; im internen Netz (http) selbst erzeugen
  const kennung = () => { const b = crypto.getRandomValues(new Uint8Array(16)); b[6] = b[6] & 15 | 64; b[8] = b[8] & 63 | 128;
    return [...b].map((x, i) => ([4, 6, 8, 10].includes(i) ? '-' : '') + x.toString(16).padStart(2, '0')).join(''); };
  let id = kennung(), striche = [], strich = null, laeuft = false;

  // ---- Unterschrift: Punkte als Anteil der Feldgröße (0–1) merken, damit Drehen des Tablets nichts zerstört
  const cv = $('unterschrift'), cx = cv.getContext('2d');
  function malen(c, w, h, dicke) {
    c.lineCap = c.lineJoin = 'round'; c.strokeStyle = c.fillStyle = '#00007a'; c.lineWidth = dicke;
    for (const s of striche) {
      c.beginPath(); c.moveTo(s[0][0] * w, s[0][1] * h);
      if (s.length === 1) { c.arc(s[0][0] * w, s[0][1] * h, dicke / 2, 0, 7); c.fill(); continue; }
      for (let i = 1; i < s.length - 1; i++) c.quadraticCurveTo(s[i][0] * w, s[i][1] * h, (s[i][0] + s[i + 1][0]) / 2 * w, (s[i][1] + s[i + 1][1]) / 2 * h);
      c.lineTo(s.at(-1)[0] * w, s.at(-1)[1] * h); c.stroke();
    }
  }
  function zeichnen() {
    const r = cv.getBoundingClientRect(), f = window.devicePixelRatio || 1;
    if (!r.width) return;
    const w = Math.round(r.width * f), h = Math.round(r.height * f);
    if (cv.width !== w || cv.height !== h) { cv.width = w; cv.height = h; }
    cx.clearRect(0, 0, w, h); malen(cx, w, h, 2.4 * f); $('hinweis').hidden = striche.length > 0;
  }
  const ort = e => { const r = cv.getBoundingClientRect(); return [+((e.clientX - r.left) / r.width).toFixed(4), +((e.clientY - r.top) / r.height).toFixed(4)]; };
  cv.addEventListener('pointerdown', e => { if (strich || e.button) return; e.preventDefault(); cv.setPointerCapture(e.pointerId); strich = e.pointerId; striche.push([ort(e)]); melden(''); zeichnen(); });
  cv.addEventListener('pointermove', e => { if (e.pointerId !== strich) return; for (const x of e.getCoalescedEvents?.() || [e]) striche.at(-1).push(ort(x)); zeichnen(); });
  for (const t of ['pointerup', 'pointercancel']) cv.addEventListener(t, e => { if (e.pointerId === strich) { strich = null; sichern(); } });
  $('neu').onclick = () => { striche = []; zeichnen(); sichern(); };
  new ResizeObserver(zeichnen).observe(cv);
  const strichlaenge = () => striche.reduce((a, s) => a + s.slice(1).reduce((b, p, i) => b + Math.hypot(p[0] - s[i][0], p[1] - s[i][1]), 0), 0);
  function bild() { // auf den beschriebenen Bereich zuschneiden, damit die Unterschrift in der PDF groß genug ist
    const r = cv.getBoundingClientRect(), k = 900 / r.width, W = 900, H = Math.round(r.height * k), a = striche.flat(), c = document.createElement('canvas');
    const x0 = Math.max(0, Math.min(...a.map(p => p[0])) * W - 12), x1 = Math.min(W, Math.max(...a.map(p => p[0])) * W + 12);
    const y0 = Math.max(0, Math.min(...a.map(p => p[1])) * H - 12), y1 = Math.min(H, Math.max(...a.map(p => p[1])) * H + 12);
    c.width = Math.max(24, Math.round(x1 - x0)); c.height = Math.max(24, Math.round(y1 - y0));
    const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.translate(-x0, -y0); malen(g, W, H, 5); return c.toDataURL('image/png');
  }

  // ---- Formular
  function wert(p, w) { p.dataset.w = w; for (const b of p.querySelectorAll('.wahl button')) b.setAttribute('aria-pressed', b.dataset.w === w); }
  function stand() {
    const n = punkte.filter(p => p.dataset.w).length, s = punkte.filter(p => p.dataset.w === 'S').length;
    $('stand').textContent = `${n} von ${punkte.length}` + (s ? ` · ${s} ${s === 1 ? 'Störung' : 'Störungen'}` : ''); $('balken').style.width = n / punkte.length * 100 + '%';
  }
  const daten = () => ({ id, fahrzeug: $('fahrzeug').value, datum: $('datum').value, name: $('name').value, bemerkungen: $('bemerkungen').value,
    punkte: Object.fromEntries(punkte.map(p => [p.dataset.k, { w: p.dataset.w || '', n: p.querySelector('.notiz').value }])) });
  function sichern() { try { localStorage.setItem(KEY, JSON.stringify({ ...daten(), striche, zeit: Date.now() })); } catch {} }
  function setzen(d) {
    id = d.id || kennung(); $('fahrzeug').value = d.fahrzeug || ''; if ($('fahrzeug').selectedIndex < 0) $('fahrzeug').value = '';
    $('datum').value = d.datum || heute(); $('name').value = d.name || ''; $('bemerkungen').value = d.bemerkungen || '';
    for (const p of punkte) { const x = d.punkte?.[p.dataset.k] || {}; wert(p, x.w || ''); p.querySelector('.notiz').value = x.n || ''; }
    striche = d.striche || []; zeichnen(); stand(); melden('');
  }
  function leeren(fahrzeug = '', name = '') { setzen({ fahrzeug, name }); try { localStorage.removeItem(KEY); } catch {} }
  form.addEventListener('click', e => { const b = e.target.closest('.wahl button'); if (!b) return; const p = b.closest('.punkt'); wert(p, p.dataset.w === b.dataset.w ? '' : b.dataset.w); p.classList.remove('offen'); stand(); sichern(); });
  form.addEventListener('input', sichern);
  function melden(t, ziel) { $('fehler').textContent = t; $('fehler').hidden = !t; if (ziel) { ziel.scrollIntoView({ block: 'center' }); ziel.focus?.(); } }
  function fragen(titel, text, ja) { return new Promise(r => { const d = $('frage'); $('frage-t').textContent = titel; $('frage-x').textContent = text; $('ja').textContent = ja;
    const ende = x => { d.onclose = null; if (d.open) d.close(); r(x); }; $('ja').onclick = () => ende(true); $('nein').onclick = () => ende(false); d.onclose = () => r(false); d.showModal(); }); }
  $('leeren').onclick = async () => { if (await fragen('Formular leeren?', 'Alle Eingaben auf diesem Gerät gehen verloren.', 'Leeren')) { leeren($('fahrzeug').value); scrollTo(0, 0); } };

  $('senden').onclick = async () => {
    if (laeuft) return; melden('');
    if (!$('fahrzeug').value) return melden('Bitte ein Fahrzeug auswählen.', $('fahrzeug'));
    if (!$('datum').value) return melden('Bitte das Datum eintragen.', $('datum'));
    if ($('name').value.trim().length < 3) return melden('Bitte den Namen eintragen.', $('name'));
    const offen = punkte.filter(p => !p.dataset.w);
    if (offen.length === punkte.length) return melden('Es ist noch kein Prüfpunkt ausgefüllt.', punkte[0].querySelector('button'));
    if (strichlaenge() < .15) return melden('Bitte unterschreiben.', cv);
    if (offen.length) {
      for (const p of offen) p.classList.add('offen');
      const n = offen.slice(0, 5).map(p => p.querySelector('.name').textContent).join(', ') + (offen.length > 5 ? ' …' : '');
      if (!await fragen(offen.length === 1 ? '1 Punkt ist noch offen' : offen.length + ' Punkte sind noch offen', n + '. Trotzdem absenden? Offene Punkte bleiben in der PDF leer.', 'Trotzdem absenden')) return offen[0].scrollIntoView({ block: 'center' });
    }
    laeuft = true; $('senden').disabled = true; $('senden').textContent = 'Wird gesendet …'; sichern();
    try {
      const st = new AbortController(), uhr = setTimeout(() => st.abort(), 45000); let r, a;
      try { r = await fetch('senden.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...daten(), unterschrift: bild() }), signal: st.signal }); a = await r.json(); }
      catch { throw Error('Keine Verbindung zum Server. Deine Eingaben sind auf diesem Gerät gesichert. Bitte später noch einmal absenden.'); }
      finally { clearTimeout(uhr); }
      if (r.status === 401) { location.href = './?f=' + encodeURIComponent($('fahrzeug').value); return; }   // PIN geändert: neu fragen, der Entwurf bleibt
      if (!r.ok) throw Error(a.fehler || 'Das Absenden hat nicht geklappt.');
      $('fertig-x').textContent = a.mail ? 'Die PDF ist im Archiv und wird jetzt per E-Mail verschickt.' : 'Die PDF ist im Archiv.'; $('fertig-d').textContent = a.datei;
      const name = $('name').value; leeren(); $('weiter').onclick = () => { $('fertig').hidden = true; form.hidden = document.querySelector('.leiste').hidden = false; leeren('', name); scrollTo(0, 0); };
      form.hidden = document.querySelector('.leiste').hidden = true; $('fertig').hidden = false; scrollTo(0, 0); $('weiter').focus({ preventScroll: true });
    } catch (x) { melden(x.message); $('fehler').scrollIntoView({ block: 'center' }); }
    finally { laeuft = false; $('senden').disabled = false; $('senden').textContent = 'Prüfung absenden'; }
  };

  // ---- Start: Entwurf (höchstens 7 Tage alt) wiederherstellen, Fahrzeug aus dem QR-Code übernehmen
  let d = {}; try { d = JSON.parse(localStorage.getItem(KEY)) || {}; } catch {}
  if (!(Date.now() - d.zeit < 6048e5)) d = {};
  setzen(d); const wahl = form.dataset.wahl;
  if (wahl && [...$('fahrzeug').options].some(o => o.value === wahl) && $('fahrzeug').value !== wahl) {
    if (!d.fahrzeug || !punkte.some(p => p.dataset.w)) { $('fahrzeug').value = wahl; }
    else fragen('Angefangene Prüfung gefunden', 'Auf diesem Gerät liegt noch eine nicht abgesendete Prüfung für ' + ($('fahrzeug').value ? $('fahrzeug').selectedOptions[0].textContent : 'ein anderes Fahrzeug') + '. Verwerfen und das gescannte Fahrzeug prüfen?', 'Verwerfen').then(x => { if (x) leeren(wahl); });
  }
})();
