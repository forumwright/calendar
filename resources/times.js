// People whose time the site can't know read their own: instead of ours where one event stands, and beside it in a list. This is asked for in the
// page's head and runs while the browser is still reading the page, so nobody sees one time turn into another, no line moves, and a screen reader
// only ever finds the last words. A place whose name this browser doesn't know keeps what the page said, which names it.
(() => {
  if (window.calendarTimes) return; // two blocks on one page
  const root = document.documentElement, mine = Intl.DateTimeFormat().resolvedOptions().timeZone, formats = {};
  let picked; // the clock a member picked, which OnPage::clock() puts in the head. Everybody else reads their device's
  const theirs = () => (picked ??= document.querySelector('meta[name="calendar-zone"]')?.content ?? '') || undefined;
  const say = (at, options) => (formats[JSON.stringify(options)] ??= new Intl.DateTimeFormat(root.lang || undefined, { ...options, timeZone: options.timeZone ?? theirs() })).format(at * 1000).replace(/\u202f/g, ' ').replace(/^(\d+):00( [AP]M)$/, '$1$2');
  const clock = { hour: 'numeric', minute: '2-digit' }, short = { weekday: 'short', month: 'short', day: 'numeric' }, long = { weekday: 'long', month: 'long', day: 'numeric' }, date = { ...short, year: 'numeric' };
  const same = (at, zone, what = { ...short, ...clock }) => say(at, { ...what, timeZone: zone }) === say(at, what); // there and here
  const pair = text => text.split(',').map(Number), tied = s => s.replace(/ /g, '\u00a0'); // no date or time breaks apart in a large line

  // "7 to 8:30 PM", and for a day or more "Mon, Dec 21, 9 AM to Tue, Jan 5, 5 PM"
  const isLong = (from, to) => to - from >= 86400;
  function span(text, from, to, timeZone, tie = s => s) {
    let a = say(from, { ...clock, timeZone }), b = say(to, { ...clock, timeZone });
    if (isLong(from, to)) [a, b] = [`${say(from, { ...short, timeZone })}, ${a}`, `${say(to, { ...short, timeZone })}, ${b}`];
    else if (/ [AP]M$/.test(a) && a.slice(-3) === b.slice(-3)) a = a.slice(0, -3);
    return text.replace(':from', () => tie(a)).replace(':to', () => tie(b));
  }

  // "Today", "Tomorrow", or nothing
  const near = (at, words, now = Date.now() / 1000) => words && JSON.parse(words)[[0, 1].find(n => say(now + n * 86400, date) === say(at, date))];

  const ways = {
    // Where one event stands. Below it stays the time where the event is, when that's another one.
    calWhen(el, { calWhen, calZone, calThere, calSpan, calIn, calNear }) {
      const [from, to] = pair(calWhen), time = el.querySelector('time'), there = el.querySelector('small'), said = span(calSpan, from, to);
      if (!same(from, calZone)) {
        const large = isLong(from, to) ? span(calSpan, from, to, undefined, tied) : tied(near(from, calNear) ?? say(from, long)) + (time ? '' : ' · ' + tied(said));
        if (there) {
          const at = calIn.replace(':when', () => span(calSpan, from, to, calThere)) + (isLong(from, to) || same(from, calThere, short) ? '' : ', ' + say(from, { ...short, timeZone: calThere }));
          there.hidden = same(from, calThere); there.textContent = at;
        }
        el.querySelector('b').textContent = large;
        if (time) time.textContent = said;
      }
      el.querySelector('.cal-muted')?.remove(); // the name of a place: from here on it's theirs
    },
    calAt(el, { calAt, calZone }) { // the date you could tear off
      const at = Number(calAt), [month, day, week] = el.children;
      if (same(at, calZone, short)) return;
      month.dataset.w = say(at, { month: 'short' }); day.textContent = say(at, { day: 'numeric' }); week.dataset.w = say(at, { weekday: 'short' });
    },
    calSpoken(el, { calSpoken, calZone }) { // a link to a date of one that repeats
      const at = Number(calSpoken), time = el.querySelector('[data-cal-clock]');
      el.setAttribute('aria-label', [long, clock].reduce((label, what) => label.replace(say(at, { ...what, timeZone: calZone }), () => say(at, what)), el.getAttribute('aria-label')));
      if (time) time.textContent = say(at, clock);
    },
    calUntil(el, { calUntil, calSay }) {
      const [end, now] = pair(calUntil);
      el.textContent = calSay.replace(':time', () => end - now > 43200 && say(end - 1, date) !== say(now, date) ? say(end - 1, short) : say(end, clock));
    },
    calNext(el, { calNext, calNear }) {
      const [at, now] = pair(calNext);
      el.textContent = `${near(at, calNear, now) ?? say(at, { weekday: 'long' })}, ${say(at, clock)}`;
    },
    calYours(el, { calYours, calZone, calSay, calSpan, calBrief, calTip }) { // beside ours: "8 to 9:30 PM for you"
      const [from, to] = pair(calYours);
      if (same(from, calZone)) return;
      const other = !same(from, calZone, short), brief = (other ? say(from, { weekday: 'short' }) + ' ' : '') + say(from, clock);
      const said = calSay.replace(':when', () => calBrief !== undefined ? brief : (other && !isLong(from, to) ? say(from, short) + ', ' : '') + span(calSpan, from, to));
      if (calTip === undefined) { el.textContent = said; el.hidden = false; return; }
      const a = el.closest('a'), label = a.getAttribute('aria-label');
      a.title = said;
      if (label) a.setAttribute('aria-label', label + ', ' + said); else { el.className = 'cal-said'; el.textContent = ', ' + said; el.hidden = false; }
    },
    calElse(el, { calElse }) { const now = Date.now() / 1000, o = { hour: 'numeric', day: 'numeric' }; el.hidden = say(now, { ...o, timeZone: calElse }) === say(now, o); },
  };
  const all = Object.keys(ways).map(way => `[data-${way.replace(/[A-Z]/g, c => '-' + c.toLowerCase())}]:not([data-cal-done])`).join();

  // Each once. While the page is still coming in, only what's there to its end: something follows it, or what it's in.
  const whole = el => { for (; el; el = el.parentElement) if (el.nextSibling) return true; return document.readyState !== 'loading'; };
  function yours() {
    for (const el of document.querySelectorAll(all)) {
      if (!whole(el)) continue;
      for (const way in ways) if (way in el.dataset) try { ways[way](el, el.dataset); } catch (e) { if (!(e instanceof RangeError)) console.error(e); } // a place this browser doesn't know
      el.dataset.calDone = '';
    }
  }
  root.classList.add('cal-times'); // until its turn has come, a line only keeps its room: see calendar.css
  // It stays, for what comes in later, and for a line that the page has written again: that one has lost its mark
  new MutationObserver(yours).observe(root, { childList: true, subtree: true, attributeFilter: ['data-cal-done'] });
  document.addEventListener('DOMContentLoaded', yours);
  window.calendarTimes = { say, mine };
})();
