/* APRENDIZ – Consultoria & Formação · scripts globais */
(function () {
  "use strict";
  var doc = document.documentElement;
  doc.classList.add("js");

  /* ---- Cabeçalho: transparente sobre o Hero, branco ao fazer scroll ---- */
  var header = document.querySelector(".site-header");
  var hasHero = !!document.querySelector(".hero");
  if (header && hasHero) {
    var onScroll = function () {
      header.classList.toggle("is-solid", window.scrollY > 40);
    };
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });
  }

  /* ---- Menu móvel em ecrã inteiro ---- */
  var toggle = document.querySelector(".nav-toggle");
  var menu = document.getElementById("mobile-menu");
  function setMenu(open) {
    document.body.classList.toggle("menu-open", open);
    toggle.setAttribute("aria-expanded", String(open));
    toggle.setAttribute("aria-label", open ? "Fechar menu" : "Abrir menu");
    menu.setAttribute("aria-hidden", String(!open));
    if (open) { var first = menu.querySelector("a"); if (first) first.focus(); }
  }
  if (toggle && menu) {
    toggle.addEventListener("click", function () {
      setMenu(!document.body.classList.contains("menu-open"));
    });
    menu.addEventListener("click", function (e) { if (e.target.closest("a")) setMenu(false); });
    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && document.body.classList.contains("menu-open")) { setMenu(false); toggle.focus(); }
    });
    window.addEventListener("resize", function () {
      if (window.innerWidth >= 1180 && document.body.classList.contains("menu-open")) setMenu(false);
    });
  }

  /* ---- Fade-in ao fazer scroll ---- */
  var reveals = document.querySelectorAll(".reveal");
  if ("IntersectionObserver" in window) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add("is-visible"); io.unobserve(en.target); }
      });
    }, { rootMargin: "0px 0px -8% 0px", threshold: 0.08 });
    reveals.forEach(function (el) { io.observe(el); });
  } else {
    reveals.forEach(function (el) { el.classList.add("is-visible"); });
  }

  /* ---- Imagens que falhem: mantém o bloco com fundo neutro ---- */
  document.querySelectorAll(".figure img, .hero__media img").forEach(function (img) {
    img.addEventListener("error", function () { img.parentElement.classList.add("img-fallback"); });
  });

  /* ---- Submenus do menu principal (seta) ---- */
  var subs = document.querySelectorAll(".has-sub");
  function closeSubs(except) {
    subs.forEach(function (li) {
      if (li === except) return;
      li.classList.remove("open");
      var b = li.querySelector(".sub-toggle"); if (b) b.setAttribute("aria-expanded", "false");
    });
  }
  subs.forEach(function (li) {
    var b = li.querySelector(".sub-toggle");
    if (!b) return;
    b.addEventListener("click", function (e) {
      e.stopPropagation();
      var open = !li.classList.contains("open");
      closeSubs(li);
      li.classList.toggle("open", open);
      b.setAttribute("aria-expanded", String(open));
    });
    li.addEventListener("focusout", function (e) { if (!li.contains(e.relatedTarget)) closeSubs(); });
  });
  document.addEventListener("click", function (e) { if (!e.target.closest(".has-sub")) closeSubs(); });
  document.addEventListener("keydown", function (e) { if (e.key === "Escape") closeSubs(); });

  /* ---- Consultoria: destaca a área visível na barra de áreas ---- */
  var idxLinks = document.querySelectorAll(".svc-index a[href^='#']");
  if (idxLinks.length && "IntersectionObserver" in window) {
    var byId = {};
    idxLinks.forEach(function (a) { byId[a.getAttribute("href").slice(1)] = a; });
    var obs = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        idxLinks.forEach(function (a) { a.classList.remove("is-active"); a.removeAttribute("aria-current"); });
        var l = byId[en.target.id]; if (l) { l.classList.add("is-active"); l.setAttribute("aria-current", "true"); }
      });
    }, { rootMargin: "-45% 0px -50% 0px" });
    Object.keys(byId).forEach(function (id) { var el = document.getElementById(id); if (el) obs.observe(el); });
  }

  /* ---- Filtros de formações ---- */
  var filterBtns = document.querySelectorAll(".filter-btn");
  var courses = document.querySelectorAll(".course[data-cat]");
  var counter = document.getElementById("course-count");
  filterBtns.forEach(function (btn) {
    btn.addEventListener("click", function () {
      var f = btn.getAttribute("data-filter");
      filterBtns.forEach(function (b) { b.setAttribute("aria-pressed", String(b === btn)); });
      var n = 0;
      courses.forEach(function (c) {
        var show = f === "todas" || c.getAttribute("data-cat") === f;
        c.hidden = !show; if (show) n++;
      });
      if (counter) counter.textContent = n + (n === 1 ? " formação" : " formações");
    });
  });

  /* ---- Pré-seleção da formação no formulário (?curso=Excel) ---- */
  var params = new URLSearchParams(window.location.search);
  var curso = params.get("curso");
  var cursoSelect = document.getElementById("f-curso");
  if (curso && cursoSelect) {
    Array.prototype.forEach.call(cursoSelect.options, function (o) { if (o.value === curso) cursoSelect.value = curso; });
  }
  var assunto = params.get("assunto");
  var assuntoSelect = document.getElementById("c-assunto");
  if (assunto && assuntoSelect) {
    Array.prototype.forEach.call(assuntoSelect.options, function (o) { if (o.value === assunto) assuntoSelect.value = assunto; });
  }

  /* ---- Data mínima = hoje ---- */
  var today = new Date(); today.setMinutes(today.getMinutes() - today.getTimezoneOffset());
  document.querySelectorAll('input[type="date"]').forEach(function (d) { d.min = today.toISOString().slice(0, 10); });

  /* ---- Validação e envio de formulários ----
     Por omissão os formulários não têm servidor. Defina o atributo
     data-endpoint="https://formspree.io/f/xxxx" (ou outro serviço) no <form>
     para que os dados sejam enviados por POST. */
  var MESSAGES = {
    valueMissing: "Este campo é obrigatório.",
    typeMismatch: "Verifique o formato introduzido.",
    patternMismatch: "Verifique o formato introduzido.",
    rangeUnderflow: "O valor é demasiado baixo.",
    rangeOverflow: "O valor é demasiado alto."
  };
  function errorFor(input) {
    var v = input.validity;
    for (var k in MESSAGES) { if (v[k]) return MESSAGES[k]; }
    return "";
  }
  function check(input) {
    var field = input.closest(".field");
    if (!field) return input.checkValidity();
    var msg = errorFor(input);
    field.classList.toggle("has-error", !!msg);
    var out = field.querySelector(".error-msg");
    if (out) out.textContent = msg;
    input.setAttribute("aria-invalid", msg ? "true" : "false");
    return !msg;
  }


  /* ---- Aviso (pop-up) com os campos obrigatórios em falta ---- */
  function nomeCampo(i) {
    if (i.type === "checkbox") {
      if (i.closest(".terms--q")) return "Condições da reserva (marque todas as caixas)";
      if (i.closest(".consent")) return "Autorização para utilizarmos os seus dados (caixa no fim do formulário)";
      var sp = i.closest("label") && i.closest("label").querySelector("span");
      if (sp) return sp.textContent.replace(/:\s*$/, "").trim();
    }
    var l = i.id && document.querySelector('label[for="' + i.id + '"]');
    if (!l) { var f = i.closest(".field"); l = f && f.querySelector("label"); }
    var t = (l ? l.textContent : (i.getAttribute("aria-label") || i.name || "")).replace(/\*/g, "").replace(/\s+/g, " ").trim();
    if (i.validity && !i.validity.valueMissing) t += " (verifique o formato)";
    return t;
  }
  window.avisoCampos = function (inputs, extra) {
    var nomes = (extra || []).slice();
    inputs.forEach(function (i) {
      var n = nomeCampo(i); if (n && nomes.indexOf(n) < 0) nomes.push(n);
      var c = i.closest(".consent");
      if (c) { c.classList.add("has-error"); i.addEventListener("change", function () { if (i.checked) c.classList.remove("has-error"); }, { once: true }); }
    });
    if (!nomes.length) return;
    var old = document.querySelector(".aviso"); if (old) old.remove();
    var back = document.createElement("div");
    back.className = "aviso"; back.setAttribute("role", "alertdialog"); back.setAttribute("aria-modal", "true"); back.setAttribute("aria-labelledby", "aviso-t");
    var box = document.createElement("div"); box.className = "aviso__box";
    var h = document.createElement("h3"); h.id = "aviso-t"; h.textContent = "Faltam campos obrigatórios";
    var p = document.createElement("p"); p.textContent = "Para enviar, preencha os seguintes campos (assinalados a vermelho):";
    var ul = document.createElement("ul");
    nomes.forEach(function (n) { var li = document.createElement("li"); li.textContent = n; ul.appendChild(li); });
    var b = document.createElement("button"); b.type = "button"; b.className = "btn btn--primary"; b.textContent = "OK, vou preencher";
    box.appendChild(h); box.appendChild(p); box.appendChild(ul); box.appendChild(b); back.appendChild(box);
    document.body.appendChild(back);
    var fechar = function () {
      back.remove(); document.removeEventListener("keydown", esc);
      var f = inputs[0]; if (f) { f.scrollIntoView({ behavior: "smooth", block: "center" }); setTimeout(function () { f.focus({ preventScroll: true }); }, 300); }
    };
    var esc = function (e) { if (e.key === "Escape") fechar(); };
    b.addEventListener("click", fechar);
    back.addEventListener("click", function (e) { if (e.target === back) fechar(); });
    document.addEventListener("keydown", esc);
    b.focus();
  };

  document.querySelectorAll("form[data-form]").forEach(function (form) {
    form.setAttribute("novalidate", "");
    var inputs = form.querySelectorAll("input, select, textarea");
    inputs.forEach(function (i) {
      i.addEventListener("blur", function () { if (i.value) check(i); });
      i.addEventListener("input", function () { if (i.closest(".has-error")) check(i); });
    });
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var bads = [];
      inputs.forEach(function (i) { if (!check(i) && !i.closest(".hp-field")) bads.push(i); });
      if (bads.length) { window.avisoCampos(bads); return; }

      var status = form.querySelector(".form-status");
      var btn = form.querySelector('[type="submit"]');
      var success = form.getAttribute("data-success") || "Obrigado! Recebemos o seu pedido e entraremos em contacto brevemente.";
      var endpoint = form.getAttribute("data-endpoint");
      var done = function (msg) {
        status.textContent = msg; status.hidden = false; status.focus();
        if (btn) btn.disabled = false;
      };
      if (btn) btn.disabled = true;
      if (endpoint) {
        var data = {};
        new FormData(form).forEach(function (v, k) { data[k] = v; });
        data.pagina = document.title;
        fetch(endpoint, { method: "POST", body: JSON.stringify(data), headers: { "Content-Type": "application/json", Accept: "application/json" } })
          .then(function (r) { if (!r.ok) throw new Error(); form.reset(); done(success); })
          .catch(function () { done("Não foi possível enviar o pedido. Tente novamente ou contacte-nos pelo WhatsApp/telefone +244 923 35 35 34."); });
      } else {
        form.reset();
        done(success);
      }
    });
  });

})();
