/**
 * Turns <select multiple class="pswh-multiselect"> into a dropdown with checkboxes.
 * The original select stays in the form (hidden) so it is still what gets submitted.
 */
(function () {
  'use strict';

  var t = window.pswhMultiselect || {};
  var text = {
    placeholder: t.placeholder || 'Select...',
    selected: t.selected || 'selected',
    all: t.all || 'Select all',
    none: t.none || 'Clear',
    search: t.search || 'Search...'
  };

  function enhance(select) {
    if (select.getAttribute('data-pswh-ready')) {
      return;
    }
    select.setAttribute('data-pswh-ready', '1');
    select.style.display = 'none';

    var wrap = document.createElement('div');
    wrap.className = 'pswh-ms';
    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-default pswh-ms-button';
    var panel = document.createElement('div');
    panel.className = 'pswh-ms-panel';
    panel.style.display = 'none';

    var options = Array.prototype.slice.call(select.options);
    var rows = [];

    function summary() {
      var labels = options.filter(function (o) { return o.selected; }).map(function (o) { return o.text; });
      var label;
      if (!labels.length) {
        label = text.placeholder;
      } else if (labels.length <= 3) {
        label = labels.join(', ');
      } else {
        label = labels.length + ' ' + text.selected;
      }
      button.innerHTML = '';
      var span = document.createElement('span');
      span.className = 'pswh-ms-label';
      span.textContent = label;
      button.appendChild(span);
      var caret = document.createElement('span');
      caret.className = 'caret';
      button.appendChild(caret);
    }

    function setAll(value) {
      rows.forEach(function (r) {
        if (r.row.style.display !== 'none') {
          r.input.checked = value;
          r.option.selected = value;
        }
      });
      summary();
    }

    var tools = document.createElement('div');
    tools.className = 'pswh-ms-tools';
    var search;
    if (options.length > 8) {
      search = document.createElement('input');
      search.type = 'text';
      search.className = 'form-control';
      search.placeholder = text.search;
      search.addEventListener('input', function () {
        var q = search.value.toLowerCase();
        rows.forEach(function (r) {
          r.row.style.display = r.option.text.toLowerCase().indexOf(q) === -1 ? 'none' : '';
        });
      });
      tools.appendChild(search);
    }
    var links = document.createElement('div');
    [[text.all, true], [text.none, false]].forEach(function (item, i) {
      var a = document.createElement('a');
      a.href = '#';
      a.textContent = item[0];
      a.addEventListener('click', function (e) { e.preventDefault(); setAll(item[1]); });
      if (i) { links.appendChild(document.createTextNode(' · ')); }
      links.appendChild(a);
    });
    tools.appendChild(links);
    panel.appendChild(tools);

    var list = document.createElement('div');
    list.className = 'pswh-ms-list';
    options.forEach(function (option) {
      var row = document.createElement('label');
      row.className = 'pswh-ms-row';
      var input = document.createElement('input');
      input.type = 'checkbox';
      input.checked = option.selected;
      input.addEventListener('change', function () {
        option.selected = input.checked;
        summary();
      });
      row.appendChild(input);
      row.appendChild(document.createTextNode(' ' + option.text));
      list.appendChild(row);
      rows.push({ row: row, input: input, option: option });
    });
    panel.appendChild(list);

    button.addEventListener('click', function () {
      panel.style.display = panel.style.display === 'none' ? 'block' : 'none';
      if (panel.style.display === 'block' && search) { search.focus(); }
    });
    document.addEventListener('click', function (e) {
      if (!wrap.contains(e.target)) { panel.style.display = 'none'; }
    });

    wrap.appendChild(button);
    wrap.appendChild(panel);
    select.parentNode.insertBefore(wrap, select);
    summary();
  }

  function init() {
    Array.prototype.forEach.call(document.querySelectorAll('select.pswh-multiselect'), enhance);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
