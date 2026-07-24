"use strict";

/* ------------------------------------------------------------------ *
 * SnapShop – Foto -> Objekt erkennen -> günstig kaufen
 * ------------------------------------------------------------------ */

const API_ENDPOINT = "api/recognize.php";
const MAX_EDGE = 1024;      // Bild vor Upload verkleinern (spart Kosten/Bandbreite)
const JPEG_QUALITY = 0.82;

const el = (id) => document.getElementById(id);

const dom = {
  fileInput:   el("fileInput"),
  preview:     el("preview"),
  placeholder: el("dropPlaceholder"),
  dropzone:    el("dropzone"),
  analyzeBtn:  el("analyzeBtn"),
  loading:     el("loading"),
  capture:     el("capture"),
  result:      el("result"),
  productBox:  el("productBox"),
  shopLinks:   el("shopLinks"),
  searchTerm:  el("searchTerm"),
  rebuildBtn:  el("rebuildBtn"),
  resetBtn:    el("resetBtn"),
  fallback:    el("fallback"),
  fallbackMsg: el("fallbackMsg"),
  manualTerm:  el("manualTerm"),
  manualBtn:   el("manualBtn"),
};

let currentImageData = null; // Base64-JPEG (ohne data:-Prefix)

/* ------------------------------------------------------------------ *
 * Shop-Links (Preisvergleiche zuerst = günstigster Preis)
 * ------------------------------------------------------------------ */
function buildShopLinks(query) {
  const q = encodeURIComponent(query.trim());
  return [
    {
      name: "idealo",
      icon: "💰",
      sub: "Preisvergleich – günstigster Händler",
      url: `https://www.idealo.de/preisvergleich/MainSearchProductCategory.html?q=${q}`,
      best: true,
    },
    {
      name: "Google Shopping",
      icon: "🛒",
      sub: "Preise vieler Shops vergleichen",
      url: `https://www.google.com/search?tbm=shop&q=${q}`,
      best: true,
    },
    {
      name: "Amazon",
      icon: "📦",
      sub: "Schnelle Verfügbarkeit",
      url: `https://www.amazon.de/s?k=${q}`,
    },
    {
      name: "eBay",
      icon: "🏷️",
      sub: "Neu & gebraucht",
      url: `https://www.ebay.de/sch/i.html?_nkw=${q}&_sop=15`, // 15 = Preis + Versand aufsteigend
    },
    {
      name: "Kleinanzeigen",
      icon: "🤝",
      sub: "Gebraucht aus der Nähe",
      url: `https://www.kleinanzeigen.de/s-${q}/k0`,
    },
  ];
}

function renderShopLinks(query) {
  dom.shopLinks.innerHTML = "";
  buildShopLinks(query).forEach((s) => {
    const a = document.createElement("a");
    a.className = "shop-link" + (s.best ? " best" : "");
    a.href = s.url;
    a.target = "_blank";
    a.rel = "noopener noreferrer";
    a.innerHTML = `
      <span class="icon">${s.icon}</span>
      <span class="info">
        <span class="name">${s.name}${s.best ? '<span class="badge-best">günstig</span>' : ""}</span>
        <span class="sub">${s.sub}</span>
      </span>
      <span class="arrow">›</span>`;
    dom.shopLinks.appendChild(a);
  });
}

/* ------------------------------------------------------------------ *
 * Ergebnis rendern
 * ------------------------------------------------------------------ */
function renderProduct(data) {
  const marke = data.marke && data.marke.trim();
  const modell = data.modell && data.modell.trim();
  const metaParts = [marke, modell, data.kategorie].filter(Boolean);
  const conf = (data.konfidenz || "").toLowerCase();

  dom.productBox.innerHTML = `
    <div class="product-title">${escapeHtml(data.produkt || "Unbekanntes Objekt")}</div>
    ${metaParts.length ? `<div class="product-meta">${escapeHtml(metaParts.join(" · "))}</div>` : ""}
    ${data.beschreibung ? `<div class="product-desc">${escapeHtml(data.beschreibung)}</div>` : ""}
    ${conf ? `<span class="chip conf-${conf}">Sicherheit: ${escapeHtml(data.konfidenz)}</span>` : ""}
  `;
}

/* ------------------------------------------------------------------ *
 * Bild einlesen + verkleinern
 * ------------------------------------------------------------------ */
function handleFile(file) {
  if (!file || !file.type.startsWith("image/")) return;

  const reader = new FileReader();
  reader.onload = (e) => {
    const img = new Image();
    img.onload = () => {
      const { canvas, dataUrl } = downscale(img);
      currentImageData = dataUrl.split(",")[1];
      dom.preview.src = canvas.toDataURL("image/jpeg", JPEG_QUALITY);
      dom.preview.hidden = false;
      dom.placeholder.hidden = true;
      dom.analyzeBtn.disabled = false;
    };
    img.src = e.target.result;
  };
  reader.readAsDataURL(file);
}

function downscale(img) {
  let { width, height } = img;
  if (width > height && width > MAX_EDGE) {
    height = Math.round((height * MAX_EDGE) / width);
    width = MAX_EDGE;
  } else if (height > MAX_EDGE) {
    width = Math.round((width * MAX_EDGE) / height);
    height = MAX_EDGE;
  }
  const canvas = document.createElement("canvas");
  canvas.width = width;
  canvas.height = height;
  canvas.getContext("2d").drawImage(img, 0, 0, width, height);
  return { canvas, dataUrl: canvas.toDataURL("image/jpeg", JPEG_QUALITY) };
}

/* ------------------------------------------------------------------ *
 * Analyse aufrufen
 * ------------------------------------------------------------------ */
async function analyze() {
  if (!currentImageData) return;
  show(dom.capture, false);
  show(dom.result, false);
  show(dom.fallback, false);
  show(dom.loading, true);

  try {
    const res = await fetch(API_ENDPOINT, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ image: currentImageData }),
    });

    const raw = await res.text();
    let data;
    try { data = JSON.parse(raw); }
    catch { throw new Error("Ungültige Antwort vom Server."); }

    if (!res.ok || data.error) {
      throw new Error(data.error || `Fehler ${res.status}`);
    }
    if (!data.erkannt) {
      throw new Error(data.beschreibung || "Objekt konnte nicht sicher erkannt werden.");
    }

    const term = data.suchbegriff ||
      [data.marke, data.modell, data.produkt].filter(Boolean).join(" ") ||
      data.produkt;

    renderProduct(data);
    dom.searchTerm.value = term;
    renderShopLinks(term);

    show(dom.loading, false);
    show(dom.result, true);
  } catch (err) {
    show(dom.loading, false);
    show(dom.fallback, true);
    dom.fallbackMsg.textContent =
      (err.message || "Erkennung nicht möglich.") +
      " Gib das Objekt einfach selbst ein:";
    show(dom.capture, true);
  }
}

/* ------------------------------------------------------------------ *
 * UI-Helfer
 * ------------------------------------------------------------------ */
function show(node, visible) { node.hidden = !visible; }

function reset() {
  currentImageData = null;
  dom.fileInput.value = "";
  dom.preview.hidden = true;
  dom.preview.src = "";
  dom.placeholder.hidden = false;
  dom.analyzeBtn.disabled = true;
  show(dom.result, false);
  show(dom.fallback, false);
  show(dom.capture, true);
  window.scrollTo({ top: 0, behavior: "smooth" });
}

function escapeHtml(str) {
  return String(str).replace(/[&<>"']/g, (c) => (
    { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]
  ));
}

/* ------------------------------------------------------------------ *
 * Events
 * ------------------------------------------------------------------ */
dom.fileInput.addEventListener("change", (e) => handleFile(e.target.files[0]));
dom.dropzone.addEventListener("click", () => dom.fileInput.click());
dom.analyzeBtn.addEventListener("click", analyze);
dom.resetBtn.addEventListener("click", reset);

dom.rebuildBtn.addEventListener("click", () => {
  const t = dom.searchTerm.value.trim();
  if (t) renderShopLinks(t);
});

dom.manualBtn.addEventListener("click", () => {
  const t = dom.manualTerm.value.trim();
  if (!t) return;
  renderProduct({ produkt: t, kategorie: "Manuelle Suche" });
  dom.searchTerm.value = t;
  renderShopLinks(t);
  show(dom.fallback, false);
  show(dom.result, true);
});
dom.manualTerm.addEventListener("keydown", (e) => {
  if (e.key === "Enter") dom.manualBtn.click();
});
