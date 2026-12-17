{{-- resources/views/superadminconsole/pages/console/tenants/_dialog.blade.php
     Confirm dialog for any submit button that has data-confirm="message".
     Optional on the button: data-title, data-ok (button text), data-cls (btn class), data-type="DELETE" (user must type it). --}}
<dialog id="tnDlg" class="tn-dlg" aria-labelledby="tnDlgTitle">
  <form method="dialog">
    <h2 class="h6 fw-semibold" id="tnDlgTitle"></h2>
    <p class="caption" id="tnDlgMsg"></p>
    <div id="tnDlgTypeWrap" class="mb-3 d-none">
      <label class="caption mb-1" for="tnDlgType" id="tnDlgTypeLbl"></label>
      <input class="form-control" id="tnDlgType" autocomplete="off">
    </div>
    <div class="d-flex justify-content-end gap-2">
      <button value="cancel" class="btn btn-light btn-sm">Cancel</button>
      <button value="ok" class="btn btn-sm" id="tnDlgOk"></button>
    </div>
  </form>
</dialog>
<style>
  .tn-dlg { border: 0; border-radius: 14px; padding: 1.25rem; width: calc(100% - 2rem); max-width: 420px; box-shadow: 0 20px 50px rgba(17,24,39,.25); }
  .tn-dlg::backdrop { background: rgba(17,24,39,.45); }
</style>
<script>
(function () {
  var dlg = document.getElementById('tnDlg'), ok = document.getElementById('tnDlgOk'),
      wrap = document.getElementById('tnDlgTypeWrap'), typed = document.getElementById('tnDlgType');

  function ask(o) {
    return new Promise(function (resolve) {
      document.getElementById('tnDlgTitle').textContent = o.title;
      document.getElementById('tnDlgMsg').textContent = o.msg;
      ok.className = 'btn btn-sm ' + o.cls; ok.textContent = o.ok;
      wrap.classList.toggle('d-none', !o.type); typed.value = ''; ok.disabled = !!o.type;
      if (o.type) document.getElementById('tnDlgTypeLbl').textContent = 'Type ' + o.type + ' to confirm';
      typed.oninput = function () { ok.disabled = typed.value.trim() !== o.type; };
      typed.onkeydown = function (e) { if (e.key === 'Enter') { e.preventDefault(); if (!ok.disabled) ok.click(); } };
      dlg.returnValue = '';
      dlg.addEventListener('close', function () { resolve(dlg.returnValue === 'ok'); }, { once: true });
      dlg.showModal();
    });
  }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-confirm]');
    if (!b || b.disabled) return;
    e.preventDefault();
    ask({
      title: b.dataset.title || 'Are you sure?', msg: b.dataset.confirm,
      ok: b.dataset.ok || 'Confirm', cls: b.dataset.cls || 'btn-primary', type: b.dataset.type || ''
    }).then(function (yes) {
      if (!yes || !b.form) return;
      var c = b.form.querySelector('[name="confirm"]');
      if (c && b.dataset.type) c.value = b.dataset.type;
      b.form.requestSubmit(b);
    });
  });
})();
</script>