// Entradas: dibuja los codigos QR, genera cada entrada como imagen y la comparte por cualquier canal (sin dependencias, salvo qrcode.js)
(function () {
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var make = function (text) { var q = window.qrcode(0, 'M'); q.addData(text); q.make(); return q; };
  $$('[data-qr]').forEach(function (el) { el.innerHTML = make(el.dataset.qr).createSvgTag({ cellSize: 4, margin: 2, scalable: true }); });

  // Reparte un texto en lineas que quepan en el ancho dado
  var wrap = function (ctx, text, max) {
    var out = [], line = '';
    String(text || '').split(/\s+/).forEach(function (w) {
      var t = line ? line + ' ' + w : w;
      if (ctx.measureText(t).width > max && line) { out.push(line); line = w; } else line = t;
    });
    if (line) out.push(line);
    return out;
  };
  // Imagen de la entrada lista para enviar: marca, evento, fecha, lugar, QR, asistente y codigo
  var draw = function (d) {
    var W = 1080, H = 1560, c = document.createElement('canvas'); c.width = W; c.height = H;
    var x = c.getContext('2d'), sans = '-apple-system, "Helvetica Neue", Helvetica, Arial, sans-serif', y;
    x.fillStyle = '#f5f2ee'; x.fillRect(0, 0, W, H);
    x.fillStyle = '#fff'; x.beginPath();
    if (x.roundRect) x.roundRect(60, 60, W - 120, H - 120, 48); else x.rect(60, 60, W - 120, H - 120);
    x.fill();
    x.textAlign = 'center'; x.fillStyle = d.accent || '#a8665a'; x.font = '44px Georgia, "Times New Roman", serif'; x.fillText(d.brand || '', W / 2, 170);
    x.fillStyle = '#1d1d1f'; x.font = '600 62px ' + sans; y = 280;
    wrap(x, d.title, W - 240).slice(0, 3).forEach(function (l) { x.fillText(l, W / 2, y); y += 76; });
    x.fillStyle = '#6e6e73'; x.font = '36px ' + sans; y += 6;
    wrap(x, d.when, W - 240).slice(0, 2).forEach(function (l) { x.fillText(l, W / 2, y); y += 48; });
    if (d.where) wrap(x, d.where, W - 240).slice(0, 2).forEach(function (l) { x.fillText(l, W / 2, y); y += 48; });
    var q = make(d.qr), n = q.getModuleCount(), size = 620, cell = Math.floor(size / (n + 4)), real = cell * n, ox = (W - real) / 2, oy = Math.max(y + 50, 540);
    x.fillStyle = '#1d1d1f';
    for (var r = 0; r < n; r++) for (var k = 0; k < n; k++) if (q.isDark(r, k)) x.fillRect(ox + k * cell, oy + r * cell, cell, cell);
    y = oy + real + 100;
    x.font = '600 52px ' + sans; wrap(x, d.holder, W - 240).slice(0, 2).forEach(function (l) { x.fillText(l, W / 2, y); y += 64; });
    x.fillStyle = '#6e6e73'; x.font = '38px ' + sans; x.fillText(d.type || '', W / 2, y + 4); y += 70;
    x.font = '34px ui-monospace, Menlo, Consolas, monospace'; x.fillText(d.code || '', W / 2, y);
    x.font = '30px ' + sans; x.fillText('Enseña este código al llegar. Válido para una persona.', W / 2, H - 130);
    return c;
  };
  var blobOf = function (d, cb) { draw(d).toBlob(function (b) { cb(b); }, 'image/png'); };
  var fileName = function (d) { return 'entrada-' + String(d.code || '').toLowerCase() + '.png'; };
  var download = function (d) { blobOf(d, function (b) { var a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = fileName(d); document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000); }); };
  // Anota en el panel por que canal se ha entregado la entrada
  var ping = function (card, d, via) {
    if (!window.TK_PING) return;
    var b = new URLSearchParams(); b.set('_csrf', window.CSRF || ''); b.set('t', d.code); b.set('via', via);
    fetch(window.TK_PING, { method: 'POST', body: b, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function () {
      var s = card.querySelector('.sentb'); if (s) { var labels = { whatsapp: 'WhatsApp', compartir: 'Compartida', enlace: 'Enlace copiado', imagen: 'Imagen descargada', impresa: 'Impresa' }; s.innerHTML = '<span class="badge blue"></span>'; s.firstChild.textContent = 'Entregada: ' + labels[via]; }
    }).catch(function () {});
  };
  window.TICKETS = { draw: draw };

  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-tk]'); if (!b) return;
    var via = b.getAttribute('data-tk');
    if (via === 'imprimir') { window.print(); return; }
    var card = b.closest('[data-ticket]') || document.querySelector('[data-ticket]'); if (!card) return;
    var d; try { d = JSON.parse(card.getAttribute('data-ticket')); } catch (x) { return; }
    if (via === 'imagen') { download(d); ping(card, d, via); }
    else if (via === 'compartir') {
      // Hoja de compartir del telefono (WhatsApp, Instagram, Telegram, correo, AirDrop...) con la imagen de la entrada si el navegador lo admite
      blobOf(d, function (blob) {
        var file = null; try { file = new File([blob], fileName(d), { type: 'image/png' }); } catch (x) {}
        var data = { title: d.title, text: d.text };
        if (file && navigator.canShare && navigator.canShare({ files: [file] })) data.files = [file];
        if (navigator.share) navigator.share(data).then(function () { ping(card, d, via); }).catch(function () {});
        else {
          var done = function () { var o = b.textContent; b.textContent = 'Texto copiado'; setTimeout(function () { b.textContent = o; }, 1800); ping(card, d, 'enlace'); };
          if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(d.text).then(done); else window.prompt('Copia este texto y envíalo por el canal que prefieras:', d.text);
        }
      });
    } else ping(card, d, via); // whatsapp y enlace: el propio enlace o el boton de copiar hacen el resto
  });
})();
