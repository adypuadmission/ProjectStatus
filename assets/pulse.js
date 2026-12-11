/* ADYPU Project Pulse — tiny helpers */
function ppTheme() {
  var d = document.documentElement, dark = d.dataset.theme !== 'dark';
  if (dark) d.dataset.theme = 'dark'; else delete d.dataset.theme;
  try { localStorage.setItem('pp-theme', dark ? 'dark' : 'light'); } catch (e) {}
}
document.addEventListener('click', function (e) {
  // click a password in a flash message to copy it
  if (e.target.matches('code.copy')) {
    navigator.clipboard && navigator.clipboard.writeText(e.target.textContent);
    e.target.title = 'Copied';
  }
  // close the profile menu when clicking elsewhere
  document.querySelectorAll('details.me[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
});
// Admin form: show "new person" fields only when no existing owner is chosen
(function () {
  var s = document.getElementById('ownerSel'), box = document.getElementById('newOwner');
  if (!s || !box) return;
  var t = function () { box.style.display = s.value === '0' ? '' : 'none'; };
  s.addEventListener('change', t); t();
})();
// Animate progress bars in on load
document.querySelectorAll('.bar i').forEach(function (b) { var w = b.style.width; b.style.width = '0'; requestAnimationFrame(function () { setTimeout(function () { b.style.width = w; }, 30); }); });

/* ---- Photo picker: resize in the browser (max 1280 px, JPEG) and send as hidden fields ---- */
(function () {
  var input = document.querySelector('[data-photos]'); if (!input) return;
  var box = document.querySelector('[data-previews]'), form = input.form, cap = form.querySelector('.caption-in'), count = 0;
  input.addEventListener('change', function () {
    Array.prototype.slice.call(input.files).forEach(function (file) {
      if (count >= 4 || !/^image\//.test(file.type)) return;
      count++;
      var img = new Image(), url = URL.createObjectURL(file);
      img.onload = function () {
        var max = 1280, w = img.naturalWidth, h = img.naturalHeight, k = Math.min(1, max / Math.max(w, h));
        var c = document.createElement('canvas'); c.width = Math.round(w * k); c.height = Math.round(h * k);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        var data = c.toDataURL('image/jpeg', 0.78); URL.revokeObjectURL(url);
        var fig = document.createElement('div'); fig.className = 'pv';
        fig.innerHTML = '<img alt=""><button type="button" title="Remove">×</button><input type="hidden" name="photos[]">';
        fig.querySelector('img').src = data; fig.querySelector('input').value = data;
        fig.querySelector('button').onclick = function () { fig.remove(); count--; cap.hidden = !box.children.length; };
        box.appendChild(fig); cap.hidden = false;
      };
      img.src = url;
    });
    input.value = '';
  });
})();

/* ---- Lightbox for photos ---- */
document.addEventListener('click', function (e) {
  var a = e.target.closest('[data-lightbox]'); if (!a) return;
  e.preventDefault();
  var d = document.getElementById('pp-lb');
  if (!d) {
    d = document.createElement('dialog'); d.id = 'pp-lb'; d.className = 'lightbox';
    d.innerHTML = '<img alt=""><p></p><button type="button">×</button>';
    d.addEventListener('click', function (ev) { if (ev.target === d || ev.target.tagName === 'BUTTON') d.close(); });
    document.body.appendChild(d);
  }
  d.querySelector('img').src = a.getAttribute('href'); d.querySelector('p').textContent = a.dataset.cap || '';
  d.showModal();
});
