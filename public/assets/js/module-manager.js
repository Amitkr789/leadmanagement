/* Modules page (jQuery): create, edit, availability, integration fields, delete, bulk actions, search and filter. */
$(function () {
  var $m = $('#moduleModal'); if (!$m.length) return;
  var $f = $('#moduleForm'), modal = new bootstrap.Modal($m[0]), editing = false, filter = 'all';
  var token = $('meta[name="csrf-token"]').attr('content') || $f.find('[name=_token]').val();

  // Every write goes out as POST + _method, which works on every server, with the CSRF token in body and header.
  function send(method, url, data) {
    return $.ajax({
      url: url, type: 'POST',
      data: $.extend({ _token: token, _method: method }, data || {}),
      headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' }
    });
  }
  function errMsg(x, fallback) {
    var r = x.responseJSON || {};
    if (r.message) return r.message;
    return x.status ? fallback + ' (error ' + x.status + ')' : fallback;
  }

  /* ---------- Search + filter (client side) ---------- */
  function applyFilter() {
    var q = $.trim($('#moduleSearch').val()).toLowerCase(), shown = 0;
    var counts = { all: 0, integration: 0, soon: 0, beta: 0, inactive: 0 };

    $('.js-mod-row').each(function () {
      var $r = $(this), st = $r.data('status'), off = +$r.data('active') === 0, isInt = +$r.data('int') === 1;
      counts.all++;
      if (isInt) counts.integration++;
      if (st === 'coming_soon') counts.soon++;
      if (st === 'beta') counts.beta++;
      if (off) counts.inactive++;

      var okFilter = filter === 'all' || (filter === 'integration' && isInt) || (filter === 'soon' && st === 'coming_soon')
        || (filter === 'beta' && st === 'beta') || (filter === 'inactive' && off);
      var okSearch = !q || String($r.data('search')).indexOf(q) > -1;
      var show = okFilter && okSearch;
      $r.toggleClass('d-none', !show); if (show) shown++;
    });

    $('#moduleFilters .pf-chip').each(function () {
      var f = $(this).data('filter');
      $(this).toggleClass('active', f === filter).find('.n').text('(' + counts[f] + ')');
    });
    $('.js-mod-empty').toggleClass('d-none', shown > 0 || counts.all === 0);
    $('.mm-table').closest('.table-responsive').toggleClass('d-none', shown === 0 && counts.all > 0);
    updateBulk();
  }
  $('#moduleSearch').on('input', applyFilter);
  $('#moduleFilters').on('click', '.pf-chip', function () { filter = $(this).data('filter'); applyFilter(); });

  function setList(html) { $('#moduleList').html(html); applyFilter(); }

  /* ---------- Bulk select ---------- */
  function checked() { return $('.js-mod-check:checked').map(function () { return this.value; }).get(); }
  function updateBulk() {
    var n = checked().length;
    $('#modBulk').toggleClass('d-none', n === 0).find('.js-bulk-count').text(n);
    var $all = $('.js-mod-row:not(.d-none) .js-mod-check:not(:disabled)');
    $('#modCheckAll').prop('checked', $all.length > 0 && $all.filter(':checked').length === $all.length);
  }
  $(document).on('change', '.js-mod-check', updateBulk);
  $(document).on('change', '#modCheckAll', function () {
    $('.js-mod-row:not(.d-none) .js-mod-check:not(:disabled)').prop('checked', this.checked); updateBulk();
  });
  $(document).on('click', '.js-bulk-clear', function () { $('.js-mod-check').prop('checked', false); updateBulk(); });

  $(document).on('click', '.js-mod-bulk-delete', function () {
    var ids = checked(), $btn = $(this);
    if (!ids.length) return;
    if (!confirm('Delete ' + ids.length + ' module(s)?\n\nModules used in a plan are skipped. This cannot be undone.')) return;
    $btn.prop('disabled', true);
    send('POST', $btn.data('url'), { ids: ids })
      .done(function (r) { setList(r.list); MP.toast('success', r.message); })
      .fail(function (x) { MP.toast('danger', errMsg(x, 'Unable to delete modules.')); })
      .always(function () { $btn.prop('disabled', false); });
  });

  /* ---------- Availability (Live / Beta / Coming soon) ---------- */
  $(document).on('click', '.js-bulk-avail', function () {
    var ids = checked(), $b = $(this);
    if (!ids.length) return;
    send('POST', $b.data('url'), { ids: ids, status: $b.data('status') })
      .done(function (r) { $('.js-mod-check').prop('checked', false); setList(r.list); MP.toast('success', r.message); })
      .fail(function (x) { MP.toast('danger', errMsg(x, 'Unable to update availability.')); });
  });
  $(document).on('click', '.js-mod-avail', function () {
    var $b = $(this);
    if ($b.hasClass('active')) return;
    send('PATCH', $b.data('url'), { status: $b.data('status') })
      .done(function (r) { setList(r.list); MP.toast('success', r.message); })
      .fail(function (x) { MP.toast('danger', errMsg(x, 'Unable to update availability.')); });
  });

  /* ---------- CRM starter pack ---------- */
  $(document).on('click', '.js-mod-starter', function () {
    var $btn = $(this).prop('disabled', true);
    send('POST', $btn.data('url'))
      .done(function (r) { setList(r.list); MP.toast('success', r.message); })
      .fail(function (x) { MP.toast('danger', errMsg(x, 'Unable to add the starter pack.')); })
      .always(function () { $btn.prop('disabled', false); });
  });

  /* ---------- Icon picker + brand tile preview ---------- */
  function previewBrand() {
    var icon = $.trim($f.find('[name=icon]').val()) || 'bi-puzzle';
    $('#mmBrand').css({ background: $f.find('[name=brand_bg]').val(), color: $f.find('[name=brand_fg]').val() }).find('i').attr('class', 'bi ' + icon);
  }
  function previewIcon(icon) {
    icon = $.trim(icon) || 'bi-puzzle';
    $f.find('.mm-icon-preview i').attr('class', 'bi ' + icon);
    $f.find('.pf-icon-btn').each(function () { $(this).toggleClass('active', $(this).data('icon') === icon); });
    previewBrand();
  }
  function syncInt() { $('#mmInt').toggleClass('d-none', !$f.find('[name=is_integration][type=checkbox]').prop('checked')); previewBrand(); }
  $f.on('change', '[name=is_integration][type=checkbox]', syncInt);
  $f.on('input change', '[name=brand_bg], [name=brand_fg]', previewBrand);
  $f.on('click', '.pf-icon-btn', function () { $f.find('[name=icon]').val($(this).data('icon')); previewIcon($(this).data('icon')); });
  $f.on('input', '[name=icon]', function () { previewIcon($(this).val()); });
  $f.on('input', '.pf-icon-search', function () {
    var q = $.trim($(this).val()).toLowerCase(), any = false;
    $f.find('.pf-icon-group').each(function () {
      var shown = 0;
      $(this).find('.pf-icon-btn').each(function () {
        var ok = !q || String($(this).data('tags')).toLowerCase().indexOf(q) > -1;
        $(this).toggleClass('d-none', !ok); if (ok) shown++;
      });
      $(this).toggleClass('d-none', shown === 0); if (shown) any = true;
    });
    $f.find('.pf-icon-none').toggleClass('d-none', any);
  });
  $f.on('keydown', '.pf-icon-search', function (e) { if (e.key === 'Enter') e.preventDefault(); });
  $f.on('input change', '.is-invalid', function () { $(this).removeClass('is-invalid'); });

  /* ---------- Open (create / edit) ---------- */
  $(document).on('click', '.js-mod-open', function () {
    var mod = $(this).data('module') || null;
    $f[0].reset(); $f.find('.is-invalid').removeClass('is-invalid');
    $f.find('.pf-icon-search').val('').trigger('input');
    editing = !!mod;
    $f.data('url', editing ? $(this).data('updateUrl') : $m.data('storeUrl'));
    $('#moduleModalTitle').text(editing ? 'Edit module' : 'New module');
    $f.find('.js-save-label').text(editing ? 'Save changes' : 'Create module');
    $f.find('.js-mm-key-row').toggleClass('d-none', !editing);

    if (mod) {
      $f.find('[name=label]').val(mod.label);
      $f.find('[name=description]').val(mod.description || '');
      $f.find('[name=icon]').val(mod.icon);
      $f.find('[name=is_active][type=checkbox]').prop('checked', !!mod.is_active);
      $f.find('[name=status]').prop('checked', false).filter('[value="' + (mod.status || 'live') + '"]').prop('checked', true);
      $f.find('[name=is_integration][type=checkbox]').prop('checked', !!mod.is_integration);
      $f.find('[name=integration_category]').val(mod.integration_category || 'other');
      $f.find('[name=integration_provider]').val(mod.integration_provider || '');
      if (mod.brand_bg) $f.find('[name=brand_bg]').val(mod.brand_bg);
      if (mod.brand_fg) $f.find('[name=brand_fg]').val(mod.brand_fg);
      $f.find('.js-mm-key').text(mod.key);
    }
    previewIcon($f.find('[name=icon]').val());
    syncInt();
    modal.show();
  });
  $m.on('shown.bs.modal', function () { $f.find('[name=label]').trigger('focus'); });

  /* ---------- Save ---------- */
  $f.on('submit', function (e) {
    e.preventDefault();
    var $b = $f.find('[type=submit]').prop('disabled', true); $b.find('.spinner-border').removeClass('d-none');
    $f.find('.is-invalid').removeClass('is-invalid');

    $.ajax({
      url: $f.data('url'), type: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' },
      data: $f.serialize() + (editing ? '&_method=PUT' : '')
    })
      .done(function (r) { modal.hide(); setList(r.list); MP.toast('success', r.message); })
      .fail(function (x) {
        var r = x.responseJSON || {};
        if (x.status === 422 && r.errors) {
          $.each(r.errors, function (n, msgs) {
            var $i = $f.find('[name="' + n + '"]').first().addClass('is-invalid');
            $i.parent().find('.invalid-feedback').first().text(msgs[0]);
          });
          $f.find('.is-invalid').first().trigger('focus');
        } else MP.toast('danger', errMsg(x, 'Unable to save module.'));
      })
      .always(function () { $b.prop('disabled', false).find('.spinner-border').addClass('d-none'); });
  });

  /* ---------- Switch on / off ---------- */
  $(document).on('change', '.js-mod-status', function () {
    var $sw = $(this), on = $sw.prop('checked');
    $sw.prop('disabled', true);
    send('PATCH', $sw.data('url'))
      .done(function (r) { setList(r.list); MP.toast('success', r.message); })
      .fail(function (x) { $sw.prop('checked', !on).prop('disabled', false); MP.toast('danger', errMsg(x, 'Unable to update module.')); });
  });

  /* ---------- Delete one ---------- */
  $(document).on('click', '.js-mod-delete', function () {
    var $btn = $(this), name = $btn.data('name'), used = parseInt($btn.data('used'), 10) || 0;

    if (used > 0) {
      MP.toast('warning', '"' + name + '" is used in ' + used + ' plan(s). Remove it from those plans first, or switch it off.');
      return;
    }
    if (!confirm('Delete module "' + name + '"?\n\nThis cannot be undone.')) return;

    $btn.prop('disabled', true);
    send('DELETE', $btn.data('url'))
      .done(function (r) { setList(r.list); MP.toast('success', r.message); })
      .fail(function (x) { $btn.prop('disabled', false); MP.toast('danger', errMsg(x, 'Unable to delete module.')); });
  });

  applyFilter();
});