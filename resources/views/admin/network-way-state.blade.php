{{-- Which direction menu is open on the page: x-data of something around all of them. --}}
{ at: null, ask: null,
  menu(k) { return document.getElementById('fwn-m-' + k) },
  show(k) { if (this.at === k) { return this.hide() } this.at = k; this.ask = null; this.$nextTick(() => { const m = this.menu(k); (m.querySelector('[aria-checked=true]') || m.querySelector('[role=menuitemradio]')).focus({ preventScroll: true }); m.scrollIntoView({ block: 'nearest' }) }) },
  hide(back = true) { const k = this.at; this.at = this.ask = null; if (back &amp;&amp; k) { document.getElementById('fwn-b-' + k)?.focus() } },
  sure(k, way) { this.ask = way; this.$nextTick(() => this.menu(k).querySelector('.fwn-ask[data-way=' + way + '] button').focus()) },
  go(k, to) { const a = [...this.menu(k).querySelectorAll('[role=menuitemradio]')], i = a.indexOf(document.activeElement); a[to === 'first' ? 0 : to === 'last' ? a.length - 1 : (i + to + a.length) % a.length].focus() } }
