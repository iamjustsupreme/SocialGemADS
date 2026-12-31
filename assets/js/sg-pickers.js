/**
 * SocialGem Ads — Reusable Searchable Pickers (Countries & Reader Interests)
 * Zero raw ISO code inputs; Meta-Ads-grade type-search-select-add UX.
 */
(function (global) {
  'use strict';

  const COUNTRIES = [
    ['NG','Nigeria','🇳🇬'],['US','United States','🇺🇸'],['GB','United Kingdom','🇬🇧'],['CA','Canada','🇨🇦'],
    ['GH','Ghana','🇬🇭'],['KE','Kenya','🇰🇪'],['ZA','South Africa','🇿🇦'],['AU','Australia','🇦🇺'],
    ['DE','Germany','🇩🇪'],['FR','France','🇫🇷'],['IN','India','🇮🇳'],['BR','Brazil','🇧🇷'],
    ['AE','United Arab Emirates','🇦🇪'],['NL','Netherlands','🇳🇱'],['IE','Ireland','🇮🇪'],['SG','Singapore','🇸🇬'],
    ['ES','Spain','🇪🇸'],['IT','Italy','🇮🇹'],['SE','Sweden','🇸🇪'],['NO','Norway','🇳🇴'],
    ['DK','Denmark','🇩🇰'],['CH','Switzerland','🇨🇭'],['BE','Belgium','🇧🇪'],['AT','Austria','🇦🇹'],
    ['PT','Portugal','🇵🇹'],['PL','Poland','🇵🇱'],['NZ','New Zealand','🇳🇿'],['JP','Japan','🇯🇵'],
    ['KR','South Korea','🇰🇷'],['MX','Mexico','🇲🇽'],['AR','Argentina','🇦🇷'],['CO','Colombia','🇨🇴'],
    ['CL','Chile','🇨🇱'],['EG','Egypt','🇪🇬'],['MA','Morocco','🇲🇦'],['TZ','Tanzania','🇹🇿'],
    ['UG','Uganda','🇺🇬'],['RW','Rwanda','🇷🇼'],['CM','Cameroon','🇨🇲'],['SN','Senegal','🇸🇳'],
    ['CI',"Côte d'Ivoire",'🇨🇮'],['ET','Ethiopia','🇪🇹'],['ZM','Zambia','🇿🇲'],['ZW','Zimbabwe','🇿🇼'],
    ['BW','Botswana','🇧🇼'],['NA','Namibia','🇳🇦'],['MU','Mauritius','🇲🇺'],['TN','Tunisia','🇹🇳'],
    ['DZ','Algeria','🇩🇿'],['SA','Saudi Arabia','🇸🇦'],['QA','Qatar','🇶🇦'],['KW','Kuwait','🇰🇼'],
    ['IL','Israel','🇮🇱'],['TR','Turkey','🇹🇷'],['PK','Pakistan','🇵🇰'],['BD','Bangladesh','🇧🇩'],
    ['PH','Philippines','🇵🇭'],['ID','Indonesia','🇮🇩'],['MY','Malaysia','🇲🇾'],['TH','Thailand','🇹🇭'],
    ['VN','Vietnam','🇻🇳'],['HK','Hong Kong','🇭🇰'],['TW','Taiwan','🇹🇼'],['CN','China','🇨🇳'],
    ['JM','Jamaica','🇯🇲'],['TT','Trinidad & Tobago','🇹🇹'],['BB','Barbados','🇧🇧'],['BS','Bahamas','🇧🇸'],
    ['CZ','Czechia','🇨🇿'],['FI','Finland','🇫🇮'],['GR','Greece','🇬🇷'],['HU','Hungary','🇭🇺'],
    ['RO','Romania','🇷🇴'],['UA','Ukraine','🇺🇦'],['HR','Croatia','🇭🇷'],['RS','Serbia','🇷🇸'],
    ['BG','Bulgaria','🇧🇬'],['SK','Slovakia','🇸🇰'],['SI','Slovenia','🇸🇮'],['LT','Lithuania','🇱🇹'],
    ['LV','Latvia','🇱🇻'],['EE','Estonia','🇪🇪'],['IS','Iceland','🇮🇸'],['LU','Luxembourg','🇱🇺'],
    ['PE','Peru','🇵🇪'],['EC','Ecuador','🇪🇨'],['UY','Uruguay','🇺🇾'],['CR','Costa Rica','🇨🇷'],
    ['PA','Panama','🇵🇦'],['DO','Dominican Republic','🇩🇴'],['GT','Guatemala','🇬🇹'],['PR','Puerto Rico','🇵🇷'],
    ['JO','Jordan','🇯🇴'],['LB','Lebanon','🇱🇧'],['OM','Oman','🇴🇲'],['BH','Bahrain','🇧🇭'],
    ['LK','Sri Lanka','🇱🇰'],['NP','Nepal','🇳🇵'],['CY','Cyprus','🇨🇾'],['MT','Malta','🇲🇹']
  ];

  const COUNTRY_MAP = {};
  COUNTRIES.forEach(([code, name, flag]) => { COUNTRY_MAP[code] = { code, name, flag }; });

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }

  /**
   * Multi-select searchable Country Picker (type -> search -> select -> removable pills)
   */
  function createCountryPicker(containerEl, opts) {
    const el = typeof containerEl === 'string' ? document.querySelector(containerEl) : containerEl;
    if (!el) return null;

    const selected = new Set((opts?.initial || []).map(c => String(c).trim().toUpperCase()).filter(c => COUNTRY_MAP[c]));
    const onChange = typeof opts?.onChange === 'function' ? opts.onChange : () => {};
    const placeholder = opts?.placeholder || 'Search countries (e.g., Nigeria, United States, UK)...';

    el.innerHTML = `
      <div class="sg-picker relative">
        <div class="sg-picker-pills flex flex-wrap gap-1.5 mb-2"></div>
        <div class="relative">
          <ion-icon name="search-outline" class="absolute left-3.5 top-1/2 -translate-y-1/2 text-zinc-400 text-[15px] pointer-events-none"></ion-icon>
          <input type="text" class="sg-input sg-picker-input pl-9" placeholder="${esc(placeholder)}" autocomplete="off">
        </div>
        <div class="sg-picker-menu hidden absolute left-0 right-0 mt-1.5 bg-white rounded-xl shadow-lg ring-1 ring-black/[0.06] max-h-56 overflow-y-auto z-30 py-1"></div>
      </div>
    `;

    const pillsEl = el.querySelector('.sg-picker-pills');
    const inputEl = el.querySelector('.sg-picker-input');
    const menuEl  = el.querySelector('.sg-picker-menu');

    function renderPills() {
      if (!selected.size) {
        pillsEl.innerHTML = `<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[12px] bg-black/[0.04] text-zinc-500">Worldwide (all countries)</span>`;
        return;
      }
      pillsEl.innerHTML = Array.from(selected).map(code => {
        const c = COUNTRY_MAP[code] || { code, name: code, flag: '🌍' };
        return `<span class="inline-flex items-center gap-1.5 pl-2.5 pr-1.5 py-1 rounded-full text-[12px] font-medium bg-ink text-white">
          <span>${c.flag} ${esc(c.name)}</span>
          <button type="button" data-rm="${esc(code)}" class="w-4 h-4 rounded-full hover:bg-white/20 flex items-center justify-center text-xs leading-none cursor-pointer">&times;</button>
        </span>`;
      }).join('');
      pillsEl.querySelectorAll('[data-rm]').forEach(btn => {
        btn.addEventListener('click', () => {
          selected.delete(btn.getAttribute('data-rm'));
          renderPills();
          renderMenu(inputEl.value);
          onChange(getValues());
        });
      });
    }

    function renderMenu(query) {
      const q = (query || '').trim().toLowerCase();
      const matches = COUNTRIES.filter(([code, name]) => {
        if (selected.has(code)) return false;
        if (!q) return true;
        return name.toLowerCase().includes(q) || code.toLowerCase().includes(q);
      }).slice(0, 12);

      if (!matches.length) {
        menuEl.innerHTML = `<div class="px-3.5 py-2.5 text-[12.5px] text-zinc-400">No matching countries</div>`;
      } else {
        menuEl.innerHTML = matches.map(([code, name, flag]) => `
          <button type="button" data-add="${esc(code)}" class="w-full text-left px-3.5 py-2 text-[13px] hover:bg-black/[0.04] flex items-center justify-between gap-2 cursor-pointer transition-colors">
            <span class="flex items-center gap-2"><span>${flag}</span><span class="text-ink font-medium">${esc(name)}</span></span>
            <span class="text-[11px] text-zinc-400 font-mono">${esc(code)}</span>
          </button>`).join('');
        menuEl.querySelectorAll('[data-add]').forEach(btn => {
          btn.addEventListener('mousedown', e => {
            e.preventDefault();
            selected.add(btn.getAttribute('data-add'));
            inputEl.value = '';
            renderPills();
            renderMenu('');
            onChange(getValues());
          });
        });
      }
    }

    inputEl.addEventListener('focus', () => { renderMenu(inputEl.value); menuEl.classList.remove('hidden'); });
    inputEl.addEventListener('input', () => { renderMenu(inputEl.value); menuEl.classList.remove('hidden'); });
    inputEl.addEventListener('blur', () => { setTimeout(() => menuEl.classList.add('hidden'), 150); });

    function getValues() { return Array.from(selected); }
    renderPills();
    return { getValues, setValues: (arr) => { selected.clear(); (arr || []).forEach(c => { const u = String(c).trim().toUpperCase(); if (COUNTRY_MAP[u]) selected.add(u); }); renderPills(); } };
  }

  /**
   * Meta-Ads-Style Searchable Reader Interests Picker
   * Scales cleanly to 100+ interests with search, category filter, and removable pills.
   */
  function createInterestPicker(containerEl, opts) {
    const el = typeof containerEl === 'string' ? document.querySelector(containerEl) : containerEl;
    if (!el) return null;

    const items = Array.isArray(opts?.items) ? opts.items : [];
    const selected = new Set((opts?.initial || []).map(Number).filter(Boolean));
    const onChange = typeof opts?.onChange === 'function' ? opts.onChange : () => {};

    const categories = ['All', ...Array.from(new Set(items.map(i => i.category || 'General').filter(Boolean)))];
    let activeCat = 'All';

    el.innerHTML = `
      <div class="sg-interest-picker relative">
        <div class="sg-int-pills flex flex-wrap gap-1.5 mb-2.5"></div>
        <div class="relative">
          <ion-icon name="search-outline" class="absolute left-3.5 top-1/2 -translate-y-1/2 text-zinc-400 text-[15px] pointer-events-none"></ion-icon>
          <input type="text" class="sg-input sg-int-search pl-9" placeholder="Search interests (e.g., Startups, Music, Travel, Health)..." autocomplete="off">
        </div>
        <div class="sg-int-menu hidden absolute left-0 right-0 mt-1.5 bg-white rounded-xl shadow-lg ring-1 ring-black/[0.06] z-30 overflow-hidden">
          ${categories.length > 2 ? `<div class="sg-int-cats flex items-center gap-1.5 px-3 py-2 bg-[#F7F7F5] overflow-x-auto no-scrollbar"></div>` : ''}
          <div class="sg-int-list max-h-60 overflow-y-auto py-1"></div>
        </div>
        <div class="sg-int-suggest flex flex-wrap items-center gap-1.5 mt-2.5"></div>
      </div>
    `;

    const pillsEl   = el.querySelector('.sg-int-pills');
    const searchEl  = el.querySelector('.sg-int-search');
    const menuEl    = el.querySelector('.sg-int-menu');
    const catsEl    = el.querySelector('.sg-int-cats');
    const listEl    = el.querySelector('.sg-int-list');
    const suggestEl = el.querySelector('.sg-int-suggest');

    function renderPills() {
      if (!selected.size) {
        pillsEl.innerHTML = '';
        pillsEl.classList.add('hidden');
      } else {
        pillsEl.classList.remove('hidden');
        pillsEl.innerHTML = Array.from(selected).map(id => {
          const item = items.find(x => Number(x.id) === id);
          if (!item) return '';
          return `<span class="inline-flex items-center gap-1.5 pl-3 pr-1.5 py-1 rounded-full text-[12px] font-medium bg-ink text-white">
            <span>${esc(item.title)}</span>
            <button type="button" data-rm="${id}" class="w-4 h-4 rounded-full hover:bg-white/20 flex items-center justify-center text-xs leading-none cursor-pointer">&times;</button>
          </span>`;
        }).join('');
        pillsEl.querySelectorAll('[data-rm]').forEach(btn => {
          btn.addEventListener('click', () => {
            selected.delete(Number(btn.getAttribute('data-rm')));
            renderAll();
            onChange(getValues());
          });
        });
      }
    }

    function renderSuggest() {
      const top = items.filter(i => !selected.has(Number(i.id))).slice(0, 5);
      if (!top.length) { suggestEl.innerHTML = ''; return; }
      suggestEl.innerHTML = `<span class="text-[11.5px] text-zinc-400 mr-1">Popular:</span>` + top.map(i => `
        <button type="button" data-pick="${i.id}" class="px-2.5 py-1 rounded-full text-[12px] bg-black/[0.04] hover:bg-black/[0.08] text-zinc-700 transition-colors cursor-pointer">
          + ${esc(i.title)}
        </button>`).join('');
      suggestEl.querySelectorAll('[data-pick]').forEach(btn => {
        btn.addEventListener('click', () => {
          selected.add(Number(btn.getAttribute('data-pick')));
          renderAll();
          onChange(getValues());
        });
      });
    }

    function renderCats() {
      if (!catsEl) return;
      catsEl.innerHTML = categories.map(c => `
        <button type="button" data-cat="${esc(c)}" class="px-2.5 py-1 rounded-full text-[11.5px] font-medium flex-shrink-0 cursor-pointer transition-colors ${activeCat === c ? 'bg-ink text-white' : 'bg-white text-zinc-600 hover:text-ink'}">${esc(c)}</button>
      `).join('');
      catsEl.querySelectorAll('[data-cat]').forEach(btn => {
        btn.addEventListener('mousedown', e => {
          e.preventDefault();
          activeCat = btn.getAttribute('data-cat');
          renderCats();
          renderList();
        });
      });
    }

    function renderList() {
      const q = (searchEl.value || '').trim().toLowerCase();
      const filtered = items.filter(i => {
        const catOk = activeCat === 'All' || (i.category || 'General') === activeCat;
        if (!catOk) return false;
        if (!q) return true;
        return (i.title || '').toLowerCase().includes(q) || (i.category || '').toLowerCase().includes(q);
      }).slice(0, 20);

      if (!filtered.length) {
        listEl.innerHTML = `<div class="px-3.5 py-3 text-[12.5px] text-zinc-400">No matching interests found</div>`;
        return;
      }

      listEl.innerHTML = filtered.map(i => {
        const isSel = selected.has(Number(i.id));
        return `<button type="button" data-tog="${i.id}" class="w-full text-left px-3.5 py-2 text-[13px] hover:bg-black/[0.04] flex items-center justify-between gap-2 cursor-pointer transition-colors">
          <span class="flex items-center gap-2.5 min-w-0">
            <span class="w-4 h-4 rounded flex items-center justify-center flex-shrink-0 ${isSel ? 'bg-brand-blue text-white' : 'bg-black/[0.06] text-transparent'}">
              <ion-icon name="checkmark" class="text-[12px]"></ion-icon>
            </span>
            <span class="text-ink font-medium truncate">${esc(i.title)}</span>
          </span>
          <span class="text-[11px] text-zinc-400 flex-shrink-0">${esc(i.category || 'General')}</span>
        </button>`;
      }).join('');

      listEl.querySelectorAll('[data-tog]').forEach(btn => {
        btn.addEventListener('mousedown', e => {
          e.preventDefault();
          const id = Number(btn.getAttribute('data-tog'));
          if (selected.has(id)) selected.delete(id); else selected.add(id);
          renderAll();
          onChange(getValues());
        });
      });
    }

    function renderAll() {
      renderPills();
      renderSuggest();
      renderCats();
      renderList();
    }

    searchEl.addEventListener('focus', () => { renderList(); menuEl.classList.remove('hidden'); });
    searchEl.addEventListener('input', () => { renderList(); menuEl.classList.remove('hidden'); });
    searchEl.addEventListener('blur', () => { setTimeout(() => menuEl.classList.add('hidden'), 180); });

    function getValues() { return Array.from(selected); }
    renderAll();
    return { getValues };
  }

  /**
   * Populate a standard <select> element with the full country list
   */
  function populateCountrySelect(selectEl, selectedCode) {
    const el = typeof selectEl === 'string' ? document.querySelector(selectEl) : selectEl;
    if (!el) return;
    const target = String(selectedCode || 'US').toUpperCase();
    el.innerHTML = COUNTRIES.map(([code, name, flag]) =>
      `<option value="${esc(code)}"${code === target ? ' selected' : ''}>${flag} ${esc(name)}</option>`
    ).join('');
  }

  global.SGPickers = {
    COUNTRIES,
    COUNTRY_MAP,
    createCountryPicker,
    createInterestPicker,
    populateCountrySelect,
  };
})(window);
