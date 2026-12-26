// The calendar works without this: every arrow, day and event is a link. With it, pages turn in place, an event opens in a short look over
// the calendar, and a finger can swipe.
const root = document.querySelector('[data-calendar]'), base = root?.dataset.calendar, plain = e => e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey;

const { say, mine } = window.calendarTimes; // times.js, which was here first

// ---- maps: whatever this device opens ----------------------------------------------------------------------------------------------------
for (const a of document.querySelectorAll('[data-cal-maps]')) {
  const q = encodeURIComponent(a.dataset.calMaps), who = navigator.userAgent;
  if (/Android/.test(who)) { a.href = 'geo:0,0?q=' + q; a.removeAttribute('target'); } else if (/iPhone|iPad|Macintosh/.test(who)) a.href = 'https://maps.apple.com/?q=' + q;
}

// ---- a short look ---------------------------------------------------------------------------------------------------------------------------
let dialog, opener;
async function look(url, from) {
  let html;
  try { const r = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }); if (!r.ok) throw r; html = await r.text(); } catch { location.href = from.href; return; }
  if (!dialog) {
    dialog = document.body.appendChild(Object.assign(document.createElement('dialog'), { className: 'cal-dialog' }));
    dialog.setAttribute('aria-labelledby', 'cal-dialog-title');
    dialog.addEventListener('click', e => { if (e.target === dialog || e.target.closest('[data-cal-close]')) dialog.close(); });
    dialog.addEventListener('close', () => { if (opener?.isConnected) opener.focus(); });
  }
  dialog.innerHTML = html; // made by our own server, everything people wrote is escaped
  copying(dialog);
  if (!dialog.open) { opener = from; dialog.showModal(); }
  dialog.scrollTop = 0;
  dialog.querySelector('#cal-dialog-title')?.focus();
}

// The keyboard and a screen reader begin with a box's title. Some boxes only load what's in them when they're opened.
async function title(box) {
  for (let i = 0; i < 100 && box.open && !box.querySelector('h2'); i++) await new Promise(r => setTimeout(r, 50));
  if (box.open && !box.querySelector('input:focus')) box.querySelector('h2')?.focus();
}

// A box that's a page of its own, too. What's picked in it changes it in place, and the keyboard stays on what was picked.
document.addEventListener('click', async e => {
  const a = e.target.closest?.('a[data-cal-box]');
  if (!a || plain(e)) return;
  e.preventDefault();
  const url = new URL(a.href), key = dialog?.contains(a) ? a.dataset.calKey : null;
  url.searchParams.set('part', '1');
  await look(url, a);
  if (key) dialog.querySelector(`[data-cal-key="${key}"]`)?.focus();
});
document.addEventListener('click', async e => {
  const button = e.target.closest?.('[data-cal-copy]');
  if (!button) return;
  const field = button.parentElement.querySelector('input'), word = button.querySelector('span'), was = word.textContent;
  try { await navigator.clipboard.writeText(field.value); } catch { field.select(); return; } // not allowed to: then it's marked, ready to be copied
  word.textContent = button.dataset.calCopy;
  setTimeout(() => { word.textContent = was; }, 2500);
});
const copying = where => { if (navigator.clipboard) for (const b of where.querySelectorAll('[data-cal-copy]')) b.hidden = false; };
copying(document);

// ---- boxes that are in the page already ----------------------------------------------------------------------------------------------------
document.addEventListener('click', e => {
  const open = e.target.closest?.('[data-cal-open]'), box = e.target.closest?.('dialog.cal-dialog');
  if (open) { const d = document.getElementById(open.dataset.calOpen); if (d) { e.preventDefault(); d.showModal(); title(d); } }
  // Beside a box closes it, but not with something written in it: a box gets smaller while it's being read, and then a finger is beside it
  else if (box && box !== dialog && !box.hasAttribute('x-data') && (e.target.closest('[data-cal-close]') || (e.target === box && ![...box.querySelectorAll('input[type=text], textarea')].some(i => i.value.trim())))) box.close();
});

// A phone's keyboard lies over the page, and over whatever stands at the bottom of it. Boxes stand on the keyboard instead.
const seen = window.visualViewport;
if (seen) {
  const lift = () => {
    const keys = seen.scale > 1.05 ? 0 : Math.max(0, Math.round(innerHeight - seen.height - seen.offsetTop)), up = keys > 80; // less is a browser's bar
    const field = up && !document.documentElement.classList.contains('cal-keys') && document.activeElement?.closest('.cal-dialog') ? document.activeElement : null;
    document.documentElement.classList.toggle('cal-keys', up);
    document.documentElement.style.setProperty('--cal-keys', (up ? keys : 0) + 'px');
    document.documentElement.style.setProperty('--cal-room', Math.round(seen.height) + 'px');
    if (field) requestAnimationFrame(() => field.scrollIntoView({ block: 'center' })); // the box just got smaller around it
  };
  seen.addEventListener('resize', lift); seen.addEventListener('scroll', lift);
}

// ---- an event in one sentence --------------------------------------------------------------------------------------------------------------
const quick = document.getElementById('cal-quick'), toast = document.querySelector('[data-cal-toast]');
async function begin({ day = null, from = null, to = null } = {}) {
  quick.showModal();
  for (let i = 0; i < 100 && !quick.querySelector('.cal-quick'); i++) await new Promise(r => setTimeout(r, 50)); // it's only loaded when somebody opens it
  if (!quick.querySelector('.cal-quick')) { location.href = base + '/new'; return; }
  window.Livewire.dispatch('calendar-quick', { day, from, to, zone: mine });
  quick.querySelector('input[type=text]').focus();
}
if (quick) {
  document.addEventListener('click', e => { const a = e.target.closest?.('[data-cal-new]'); if (a && !plain(e)) { e.preventDefault(); begin(); } });
  const made = () => window.Livewire.on('calendar-made', ({ title, day, month, url, but }) => {
    quick.close();
    const view = root.querySelector('#cal-title').dataset.calView, on = { month, year: day.slice(0, 4) }[view] ?? day;
    go(`${base}/${view}/${on}${view === 'month' ? '?day=' + day : ''}`);
    toast.querySelector('b').textContent = title; toast.querySelector('a').href = url; toast.querySelector('small').textContent = but || toast.dataset.calToast; toast.hidden = false;
    clearTimeout(toast.timer); toast.timer = setTimeout(() => { toast.hidden = true; }, 9000);
  });
  window.Livewire ? made() : document.addEventListener('livewire:init', made);
  toast.querySelector('button').addEventListener('click', () => { toast.hidden = true; });

  // Pressing on a free day, or pulling over a free time. Pulling is for a mouse: a finger has to be able to scroll.
  let pull = null, pulled = false;
  const free = e => e.target.closest?.('[data-cal-free]') && !e.target.closest('a, button') ? e.target.closest('[data-cal-free]') : null;
  const clock = m => say(m * 60, { hour: 'numeric', minute: '2-digit', timeZone: 'UTC' });
  root.addEventListener('pointerdown', e => {
    const c = free(e); pulled = false;
    if (!c || !('calHours' in c.dataset) || e.pointerType !== 'mouse' || e.button) return;
    const r = c.getBoundingClientRect(), at = y => Math.max(0, Math.min(1440, Math.round((y - r.top) / r.height * 48) * 30));
    pull = { c, at, a: at(e.clientY), box: null };
  });
  addEventListener('pointermove', e => {
    if (!pull) return;
    const b = pull.at(e.clientY), [from, to] = [Math.min(pull.a, b), Math.max(pull.a, b)];
    if (to - from < 30) return;
    e.preventDefault();
    pull.box ??= pull.c.appendChild(Object.assign(document.createElement('div'), { className: 'cal-pull' }));
    pull.box.style.cssText = `inset-block-start:${from / 14.4}%;block-size:${(to - from) / 14.4}%`;
    pull.box.textContent = clock(from) + ' – ' + clock(to);
    pull.times = [from, to];
  });
  addEventListener('pointerup', () => {
    if (pull?.times) { pulled = true; begin({ day: +pull.c.dataset.calFree, from: pull.times[0], to: Math.min(1440, pull.times[1]) }); pull.box.remove(); }
    pull = null;
  });
  root.addEventListener('click', e => {
    const c = free(e);
    if (!c || pulled || plain(e)) return;
    const day = +c.dataset.calFree;
    if (!('calHours' in c.dataset)) return begin({ day });
    const r = c.getBoundingClientRect(), from = Math.min(1380, Math.floor((e.clientY - r.top) / r.height * 24) * 60);
    begin({ day, from, to: from + 60 });
  });
}

// Safari goes to the top of the page when what's in it is replaced. Nobody has asked for that.
function inPlace(change) {
  const [x, y] = [scrollX, scrollY];
  change();
  if (scrollY !== y) scrollTo({ left: x, top: y, behavior: 'instant' });
}

// ---- will you be there? -----------------------------------------------------------------------------------------------------------------------
// The answer's form works by itself. Here only what's different is put in its place, and the keyboard stays where it was.
const event0 = document.querySelector('[data-calendar-event]');
async function fresh(html, key) {
  const part = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-calendar-event]');
  if (!part) return location.reload();
  inPlace(() => { event0.replaceChildren(...part.childNodes); });
  if (key !== undefined) (event0.querySelector(`#cal-signup [data-cal-key="${key}"]:not(:disabled)`) ?? event0.querySelector('#cal-signup-title'))?.focus({ preventScroll: true });
  const line = event0.querySelector('[data-cal-aloud]'), error = event0.querySelector('#cal-signup .fw-error');
  const words = (error ? [error] : [...event0.querySelectorAll('.cal-signup-top > div > *')]).map(e => e.textContent.replace(/\s+/g, ' ').trim().replace(/\.$/, '')).filter(Boolean);
  if (line && words.length) setTimeout(() => { line.textContent = words.join('. ') + '.'; }, 60);
}
document.addEventListener('submit', async e => {
  const form = e.target;
  if (!form.matches?.('[data-cal-answer], .cal-dialog [data-cal-renew]')) return;
  e.preventDefault();
  if (form.getAttribute('aria-busy')) return; // once is enough
  form.setAttribute('aria-busy', 'true');
  const data = new FormData(form, e.submitter), key = e.submitter?.dataset.calKey;
  let html;
  try { const r = await fetch(form.action, { method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } }); if (!r.ok) throw r; html = await r.text(); } catch { form.removeAttribute('aria-busy'); form.removeAttribute('data-cal-answer'); form.removeAttribute('data-cal-renew'); form.requestSubmit(e.submitter); return; } // the ordinary way, with the button that was pressed
  if (form.closest('dialog') !== dialog || !dialog) return fresh(html, key);
  dialog.innerHTML = html;
  copying(dialog);
  (dialog.querySelector(`[data-cal-key="${key}"]`) ?? dialog.querySelector('#cal-dialog-title'))?.focus();
  if ('calAnswer' in form.dataset) root ? go(location.href, { push: false, quiet: true }) : ours && again();
});
// Somebody was added or taken off in the box: the page behind it says so too
document.addEventListener('livewire:init', () => window.Livewire.on('calendar-people', async () => {
  const r = await fetch(location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
  if (r.ok && event0) fresh(await r.text());
}));

// ---- in a group ---------------------------------------------------------------------------------------------------------------------------
const ours = document.querySelector('[data-cal-ours]');
if (ours) {
  document.addEventListener('click', e => { const a = e.target.closest?.('a[data-cal-short]'); if (a && !plain(e)) { e.preventDefault(); look(ours.dataset.calOurs + '/short/' + a.dataset.calShort, a); } });
}
// Somebody has answered in the box: the list behind it says so too, and the keyboard comes back to the same event
async function again() {
  const r = await fetch(location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }), now = r.ok && new DOMParser().parseFromString(await r.text(), 'text/html').querySelector('[data-cal-ours]');
  if (!now) return;
  ours.innerHTML = now.innerHTML;
  opener = [...ours.querySelectorAll('[data-cal-short]')].find(a => a.dataset.calShort === opener?.dataset.calShort) ?? opener;
}

// ---- turning a page in place ------------------------------------------------------------------------------------------------------------------
let turn = 0, made = Date.now();
function settle() {
  made = Date.now();
  const table = root.querySelector('[data-cal-scroll]');
  if (table) table.scrollTop = table.dataset.calScroll * 52 / 60;
}
async function go(url, { push = true, focus, quiet = false } = {}) {
  const mark = ++turn, part = new URL(url, location.href);
  part.searchParams.set('part', '1'); // an address of its own, so "back" never shows half a page out of the browser's memory
  let html;
  root.setAttribute('aria-busy', 'true');
  try { const r = await fetch(part, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }); if (!r.ok || r.redirected) throw r; html = await r.text(); } catch { location.href = url; return; }
  if (mark !== turn) return; // somebody has gone on already
  const cats = root.querySelector('.cal-filter')?.scrollLeft ?? 0;
  inPlace(() => { root.innerHTML = html; });
  root.removeAttribute('aria-busy');
  if (push) history.pushState({ calendar: true }, '', url);
  const strip = root.querySelector('.cal-filter'), title = root.querySelector('#cal-title');
  if (strip) strip.scrollLeft = cats;
  settle();
  if (quiet) { opener = opener && [...root.querySelectorAll('[data-cal-short]')].find(a => a.dataset.calShort === opener.dataset.calShort) || opener; return; } // a box is open over it
  if (title) { document.title = document.title.replace(root.dataset.calTitle, () => title.dataset.calLabel); root.dataset.calTitle = title.dataset.calLabel; }
  // The keyboard stays where it was: on the same arrow, day or category, which is a new element now. Otherwise on the title, which says what changed.
  const same = focus && [...root.querySelectorAll('[data-cal]')].find(a => focus.way ? a.dataset.calWay === focus.way : focus.cat ? a.dataset.calCat === focus.cat : focus.pick && a.getAttribute('aria-current') === 'true' && a.offsetParent);
  (same || title)?.focus({ preventScroll: true });
}
if (root) {
  settle();
  history.replaceState({ calendar: true }, '');
  addEventListener('popstate', e => { if (e.state?.calendar) go(location.href, { push: false }); });
  // This page, or another one, with something about it in its address: which day is chosen, which categories are off
  const using = (key, value, url = root.querySelector('#cal-title').dataset.calHere) => { const u = new URL(url, location.href); if (value) u.searchParams.set(key, value); else u.searchParams.delete(key); return u.href; };
  document.addEventListener('click', e => {
    const a = e.target.closest?.('a[href], button[data-cal-cat]');
    if (!a || plain(e) || e.defaultPrevented) return;
    if (a.dataset.calShort) { e.preventDefault(); look(base + '/short/' + a.dataset.calShort, a); }
    else if (a.dataset.calAll) { e.preventDefault(); look(base + '/all/' + a.dataset.calAll + new URL(a.href).search, a); }
    else if ('cal' in a.dataset && root.contains(a)) {
      const { calWay: way, calCat: cat, calPick: pick, calDay: day } = a.dataset;
      e.preventDefault();
      go(cat ? using('off', a.value) : pick ? using('day', pick) : day ? using('day', day, a.href) : a.href, { focus: { way, cat, pick: !!a.closest('.cal-strip, .is-small') } });
    }
  });
  // We put the focus on what replaced the thing that was tapped. Safari draws its ring then as for the keyboard, around a day somebody touched.
  addEventListener('pointerdown', () => root.classList.add('is-by-hand'), { capture: true, passive: true });
  addEventListener('keydown', () => root.classList.remove('is-by-hand'), { capture: true });
  // A link that works like a switch answers to the space bar too
  document.addEventListener('keydown', e => { if (e.key === ' ' && e.target.matches?.('.calendar a[role=button]')) { e.preventDefault(); e.target.click(); } });
  root.addEventListener('submit', e => { if (!e.target.matches('[data-cal-search]')) return; e.preventDefault(); const url = new URL(e.target.action); for (const [k, v] of new FormData(e.target)) if (v) url.searchParams.set(k, v); go(url.href); });

  let from = null;
  root.addEventListener('touchstart', e => { from = e.touches.length === 1 && e.target.closest('[data-cal-swipe]') ? [e.touches[0].clientX, e.touches[0].clientY] : null; }, { passive: true });
  root.addEventListener('touchend', e => {
    if (!from) return;
    const x = e.changedTouches[0].clientX - from[0], y = e.changedTouches[0].clientY - from[1]; from = null;
    if (Math.abs(x) > 60 && Math.abs(x) > Math.abs(y) * 2) root.querySelector(`[data-cal-way=${(x < 0) === (document.documentElement.dir !== 'rtl') ? 'forward' : 'back'}]`)?.click();
  }, { passive: true });

  // The line for now moves along, from the minute the page was made
  setInterval(() => {
    for (const el of root.querySelectorAll('[data-cal-now]')) {
      const m = Number(el.dataset.calNow) + Math.floor((Date.now() - made) / 60000);
      if (m >= 1440) return go(location.href, { push: false });
      el.style.setProperty('--m', m);
      if (el.textContent) el.innerHTML = say(m * 60, { hour: 'numeric', minute: '2-digit', timeZone: 'UTC' }).replace(/ [AP]M$/, '<span class="cal-wide">$&</span>');
    }
  }, 20000);
}
