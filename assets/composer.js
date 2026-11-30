// Editor de publicaciones: encuadre, filtros y texto sobre la imagen, vista previa y contadores (sin dependencias)
(function () {
  var C = window.COMPOSER, form = document.getElementById('composer'); if (!C || !form) return;
  var $ = function (id) { return document.getElementById(id); };
  var cv = $('c_canvas'), body = $('c_body');
  var RATIOS = { '1:1': [1080, 1080], '4:5': [1080, 1350], '1.91:1': [1080, 566], '9:16': [1080, 1920] };
  var PRESETS = { original: {}, calido: { w: 35, s: 10, b: 4 }, frio: { w: -30, c: 6 }, vivo: { s: 35, c: 14 }, suave: { c: -16, b: 6, fade: 60 }, bn: { s: -100, c: 12 }, vintage: { w: 25, s: -25, v: 35, fade: 50 }, noche: { b: -14, c: 22, s: -8, v: 55 } };
  var st = { img: null, ratio: '4:5', zoom: 1, ox: 0.5, oy: 0.5, b: 0, c: 0, s: 0, w: 0, v: 0, fade: 0, text: '', tstyle: 'elegante', tcolor: '#ffffff', tsize: 76, ty: 0.5, dirty: false };
  var sans = '-apple-system, "Helvetica Neue", Helvetica, Arial, sans-serif';

  var wrap = function (x, text, max) {
    var out = [];
    String(text).split('\n').forEach(function (par) {
      var line = '';
      par.split(/\s+/).forEach(function (w) { var t = line ? line + ' ' + w : w; if (x.measureText(t).width > max && line) { out.push(line); line = w; } else line = t; });
      out.push(line);
    });
    return out;
  };
  var dark = function (hex) { var n = parseInt(hex.slice(1), 16); return (0.299 * (n >> 16) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255)) < 150; };

  // Dibuja la imagen final en un lienzo del ancho pedido: se usa en pequeno para la vista previa y a 1080 px para guardar
  var render = function (canvas, W) {
    var R = RATIOS[st.ratio], H = Math.round(W * R[1] / R[0]), x, i;
    canvas.width = W; canvas.height = H; x = canvas.getContext('2d');
    if (st.img) {
      var iw = st.img.naturalWidth, ih = st.img.naturalHeight, k = Math.max(W / iw, H / ih) * st.zoom, sw = W / k, sh = H / k;
      x.drawImage(st.img, (iw - sw) * st.ox, (ih - sh) * st.oy, sw, sh, 0, 0, W, H);
    } else { x.fillStyle = C.accent; x.fillRect(0, 0, W, H); }
    if (st.img && (st.b || st.c || st.s || st.w || st.fade)) {
      var d = x.getImageData(0, 0, W, H), p = d.data, br = st.b * 0.9, cf = 1 + st.c / 100 * 0.7, sf = 1 + st.s / 100, wm = st.w * 0.28, fd = st.fade / 100, r, g, b, l;
      for (i = 0; i < p.length; i += 4) {
        r = (p[i] - 128) * cf + 128 + br + wm; g = (p[i + 1] - 128) * cf + 128 + br; b = (p[i + 2] - 128) * cf + 128 + br - wm;
        l = 0.299 * r + 0.587 * g + 0.114 * b; r = l + (r - l) * sf; g = l + (g - l) * sf; b = l + (b - l) * sf;
        if (fd) { r = r * (1 - 0.22 * fd) + 44 * fd; g = g * (1 - 0.22 * fd) + 40 * fd; b = b * (1 - 0.22 * fd) + 38 * fd; }
        p[i] = r < 0 ? 0 : r > 255 ? 255 : r; p[i + 1] = g < 0 ? 0 : g > 255 ? 255 : g; p[i + 2] = b < 0 ? 0 : b > 255 ? 255 : b;
      }
      x.putImageData(d, 0, 0);
    }
    if (st.v) { var gr = x.createRadialGradient(W / 2, H / 2, Math.min(W, H) * 0.35, W / 2, H / 2, Math.max(W, H) * 0.75); gr.addColorStop(0, 'rgba(0,0,0,0)'); gr.addColorStop(1, 'rgba(0,0,0,' + (st.v / 100 * 0.7) + ')'); x.fillStyle = gr; x.fillRect(0, 0, W, H); }
    if (st.text.trim()) {
      var fs = st.tsize * W / 1080, t = st.tstyle === 'moderno' ? st.text.toUpperCase() : st.text, lh = fs * 1.22, lines, y0;
      x.textAlign = 'center'; x.textBaseline = 'middle';
      x.font = { elegante: 'italic 500 ' + fs + 'px Georgia, "Times New Roman", serif', moderno: '800 ' + fs + 'px ' + sans, etiqueta: '700 ' + fs + 'px ' + sans, neon: '700 ' + fs + 'px ' + sans, maquina: fs * 0.9 + 'px "Courier New", Courier, monospace' }[st.tstyle];
      lines = wrap(x, t, W * 0.84); y0 = H * st.ty - (lines.length - 1) * lh / 2;
      lines.forEach(function (ln, n) {
        var y = y0 + n * lh, tw = x.measureText(ln).width;
        x.shadowColor = 'transparent'; x.shadowBlur = 0;
        if (st.tstyle === 'etiqueta' || st.tstyle === 'maquina') {
          x.fillStyle = st.tstyle === 'etiqueta' ? st.tcolor : 'rgba(0,0,0,.62)';
          if (ln) x.fillRect(W / 2 - tw / 2 - fs * 0.35, y - lh / 2, tw + fs * 0.7, lh);
          x.fillStyle = st.tstyle === 'etiqueta' ? (dark(st.tcolor) ? '#fff' : '#1d1d1f') : st.tcolor;
        } else if (st.tstyle === 'neon') { x.shadowColor = st.tcolor; x.shadowBlur = fs * 0.45; x.fillStyle = '#fff'; x.fillText(ln, W / 2, y); }
        else { x.shadowColor = dark(st.tcolor) ? 'rgba(255,255,255,.55)' : 'rgba(0,0,0,.55)'; x.shadowBlur = fs * 0.22; x.fillStyle = st.tcolor; }
        x.fillText(ln, W / 2, y);
      });
      x.shadowColor = 'transparent'; x.shadowBlur = 0;
    }
  };
  var raf = 0, preview = function () { cancelAnimationFrame(raf); raf = requestAnimationFrame(function () { render(cv, 540); }); };
  var touch = function () { st.dirty = true; preview(); };

  // Imagen: fichero nuevo o la que ya tenia guardada la publicacion
  var load = function (src, isNew) { var im = new Image(); im.onload = function () { st.img = im; st.zoom = 1; st.ox = st.oy = 0.5; $('c_zoom').value = 100; if (isNew) st.dirty = true; else pickRatio(im); preview(); }; im.src = src; };
  var pickRatio = function (im) { var r = im.naturalWidth / im.naturalHeight, best = '4:5', bd = 9; Object.keys(RATIOS).forEach(function (k) { var d = Math.abs(RATIOS[k][0] / RATIOS[k][1] - r); if (d < bd) { bd = d; best = k; } }); st.ratio = best; mark('c_ratio', best); };
  $('c_file').addEventListener('change', function () { var f = this.files && this.files[0]; if (f) load(URL.createObjectURL(f), true); });
  if (cv.dataset.src) load(cv.dataset.src, false);

  var mark = function (id, v) { Array.prototype.forEach.call($(id).children, function (b) { b.classList.toggle('on', b.dataset.v === v); }); };
  var chips = function (id, fn) { $(id).addEventListener('click', function (e) { var b = e.target.closest('button'); if (!b) return; mark(id, b.dataset.v); fn(b.dataset.v); touch(); }); };
  chips('c_ratio', function (v) { st.ratio = v; });
  chips('c_tstyle', function (v) { st.tstyle = v; });
  chips('c_tcolor', function (v) { st.tcolor = v; });
  chips('c_preset', function (v) { var p = PRESETS[v]; ['b', 'c', 's', 'w', 'v'].forEach(function (k) { st[k] = p[k] || 0; $('c_' + k).value = st[k]; }); st.fade = p.fade || 0; });
  ['b', 'c', 's', 'w', 'v'].forEach(function (k) { $('c_' + k).addEventListener('input', function () { st[k] = +this.value; touch(); }); });
  $('c_zoom').addEventListener('input', function () { st.zoom = this.value / 100; touch(); });
  $('c_tsize').addEventListener('input', function () { st.tsize = +this.value; touch(); });
  $('c_ty').addEventListener('input', function () { st.ty = this.value / 100; touch(); });
  $('c_text').addEventListener('input', function () { st.text = this.value; touch(); });
  // Arrastrar para encuadrar
  var drag = null;
  cv.addEventListener('pointerdown', function (e) { if (!st.img) return; drag = { x: e.clientX, y: e.clientY, ox: st.ox, oy: st.oy }; cv.setPointerCapture(e.pointerId); });
  cv.addEventListener('pointermove', function (e) {
    if (!drag) return;
    var r = cv.getBoundingClientRect(), iw = st.img.naturalWidth, ih = st.img.naturalHeight, k = Math.max(r.width / iw, r.height / ih) * st.zoom, fx = iw * k - r.width, fy = ih * k - r.height;
    if (fx > 1) st.ox = Math.min(1, Math.max(0, drag.ox - (e.clientX - drag.x) / fx));
    if (fy > 1) st.oy = Math.min(1, Math.max(0, drag.oy - (e.clientY - drag.y) / fy));
    touch();
  });
  ['pointerup', 'pointercancel'].forEach(function (n) { cv.addEventListener(n, function () { drag = null; }); });

  // Texto: emojis, enlaces, contadores y vista previa
  var acc = function () { return C.accounts[$('c_account_id').value] || {}; };
  var ev = function () { return C.events[$('c_event_id').value] || null; };
  var insert = function (t) {
    var s = body.selectionStart, e = body.selectionEnd, v = body.value, pre = v.slice(0, s);
    if (t.length > 2 && pre && !/\s$/.test(pre)) t = (t.charAt(0) === '#' || /^http/.test(t) ? '\n\n' : ' ') + t;
    body.value = pre + t + v.slice(e); body.selectionStart = body.selectionEnd = s + t.length; body.focus(); sync();
  };
  '✨ 🥂 🍷 🌿 🌸 🕯️ 🍽️ 💐 🎉 📍 🗓️ ⏰ 💌 👉 ❤️ 🤍 🔥 ☀️ 🌙 🎶 📸 🙌 😍 😊'.split(' ').forEach(function (em) { var b = document.createElement('button'); b.type = 'button'; b.textContent = em; b.addEventListener('click', function () { insert(em); }); $('c_emoji').appendChild(b); });
  $('c_inslink').addEventListener('click', function () { var e = ev(); if (!e) { window.alert('Elige primero el evento que promociona.'); return; } insert(e.link.replace('__RED__', acc().platform || 'social')); });
  $('c_insev').addEventListener('click', function () { var e = ev(); if (!e) { window.alert('Elige primero el evento que promociona.'); return; } insert('🗓️ ' + e.when + (e.where ? '\n📍 ' + e.where : '')); });
  $('c_instags').addEventListener('click', function () { var t = $('c_hashtags').value.trim(); if (!t) { $('c_hashtags').focus(); return; } insert(t); });
  var esc = function (s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); };
  var sync = function () {
    var a = acc(), n = body.value.length, tags = (body.value.match(/#[\wáéíóúüñÁÉÍÓÚÜÑ]+/g) || []).length, cnt = $('c_count');
    cnt.textContent = a.limit ? n.toLocaleString('es-ES') + ' de ' + a.limit.toLocaleString('es-ES') + ' caracteres' : n.toLocaleString('es-ES') + ' caracteres';
    cnt.className = a.limit && n > a.limit ? 'neg' : '';
    $('c_tags').textContent = tags ? tags + (tags === 1 ? ' hashtag' : ' hashtags') : '';
    $('p_handle').textContent = $('p_handle2').textContent = (a.handle || '').replace(/^@/, ''); $('p_net').textContent = a.net || '';
    $('p_text').innerHTML = esc(body.value).replace(/(^|\s)([#@][\wáéíóúüñÁÉÍÓÚÜÑ.]+)/g, '$1<i>$2</i>').replace(/(https?:\/\/\S+)/g, '<i>$1</i>').replace(/\n/g, '<br>') || '<span class="mute">Aquí verás el texto.</span>';
    var pub = $('c_pub'), man = $('c_man'), note = $('c_apinote');
    if (pub) { pub.style.display = a.api ? '' : 'none'; pub.textContent = 'Publicar ahora en ' + (a.net || ''); man.style.display = a.api ? 'none' : ''; }
    note.textContent = a.api ? 'Cuenta conectada: se publica directamente desde aquí.' : (a.platform === 'instagram' || a.platform === 'facebook' ? 'Cuenta sin conectar: añade su identificador y su token en la pestaña Cuentas para publicar desde aquí. Mientras tanto se publica a mano, con el texto y la imagen ya preparados.' : 'En ' + (a.net || 'esta red') + ' la publicación se hace a mano: aquí dejas preparados el texto y la imagen.');
  };
  body.addEventListener('input', sync); $('c_account_id').addEventListener('change', sync);
  $('c_event_id').addEventListener('change', function () { var e = ev(), u = $('c_utm'); if (e && !u.value) u.value = e.slug; });
  sync(); preview();

  // Al guardar, la imagen sale ya recortada, con sus filtros y su texto, en JPEG (el formato que piden las redes)
  form.addEventListener('submit', function () {
    if (st.dirty && (st.img || st.text.trim())) { var out = document.createElement('canvas'); render(out, 1080); $('image_data').value = out.toDataURL('image/jpeg', 0.9); }
  });
  window.COMPOSER_STATE = st;
})();
