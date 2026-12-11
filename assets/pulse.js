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
