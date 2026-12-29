import { r as e } from "./rolldown-runtime-hePW80VL.js";
import { i as t, t as n } from "./react-BXM82Vr3.js";
import { d as r, n as i } from "./router-Dk8Vd9mm.js";
import { M as a } from "./index-BmIxVlxY.js";
import { l as o, m as s, n as c, o as l, r as u, s as d, t as f } from "./parts-DU7l-UKO.js";
var p = e(t(), 1), m = n(), h = [`popular`, `new`, `price_asc`, `price_desc`, `discount`, `rating`], g = [`topup`, `gift_card`, `voucher`, `subscription`, `item`];
function _() {
  let e2 = s(), [t2, n2] = r(), [_2, v] = (0, p.useState)(null), [y, b] = (0, p.useState)(null), [x, S] = (0, p.useState)(``), [C, w] = (0, p.useState)(t2.get(`q`) || ``), T = (0, p.useMemo)(() => ({ category: t2.get(`category`) || void 0, type: t2.get(`type`) || void 0, q: t2.get(`q`) || void 0, deals: t2.get(`deals`) === `1` || void 0, available: t2.get(`available`) === `1` || void 0, affordable: t2.get(`affordable`) === `1` || void 0, sort: t2.get(`sort`) || `popular`, page: Number(t2.get(`page`) || 1) }), [t2]), E = !!(T.category || T.type || T.q || T.deals || T.available || T.affordable);
  (0, p.useEffect)(() => {
    let t3 = true;
    return o.home().then((e3) => t3 && v(e3)).catch((n3) => t3 && S(a(n3) ? n3.message : e2(`m11.offline`, `The shop is not reachable right now.`))), () => {
      t3 = false;
    };
  }, [e2]), (0, p.useEffect)(() => {
    let t3 = true;
    return b(null), o.products({ ...T, perPage: 24 }).then((e3) => t3 && b(e3)).catch((n3) => t3 && S(a(n3) ? n3.message : e2(`m11.offline`, `The shop is not reachable right now.`))), () => {
      t3 = false;
    };
  }, [T, e2]);
  function D(e3) {
    let r2 = new URLSearchParams(t2);
    for (let [t3, n3] of Object.entries(e3)) n3 === null || n3 === `` ? r2.delete(t3) : r2.set(t3, n3);
    `page` in e3 || r2.delete(`page`), n2(r2, { replace: true });
  }
  p.useEffect(() => { w(T.q || ""); }, [T.q]);
  function O(e3) {
    e3.preventDefault(), D({ q: C.trim() || null });
  }
  let k = _2?.settings, A = (_2?.categories || []).filter((e3) => !e3.parentId);
  const wish = useWishlist(k?.wishlist_enabled, S);
  return (0, m.jsxs)(`div`, { className: `aa-page aa-page--wide st-page st-catalog`, children: [(0, m.jsxs)(`header`, { className: `st-hero aa-card aa-card--violet aa-rise`, children: [(0, m.jsxs)(`div`, { className: `st-hero-copy`, children: [(0, m.jsx)(`span`, { className: `aa-eyebrow`, children: e2(`m11.eyebrow`, `Gaming shop`) }), (0, m.jsx)(`h1`, { className: `aa-h1`, children: e2(`m11.title`, `Top-ups, gift cards & vouchers`) }), (0, m.jsx)(`p`, { className: `aa-lead`, children: e2(`m11.lead`, `Pay with your BAC balance. Codes are delivered to your order page; top-ups go straight to your game ID.`) }), (0, m.jsxs)(`form`, { className: `st-search`, role: `search`, onSubmit: O, children: [(0, m.jsx)(`input`, { className: `aa-input`, type: `search`, value: C, onChange: (e3) => w(e3.target.value), placeholder: e2("m11.search", "Search"), "aria-label": e2(`m11.search`, `Search`), maxLength: 80 }), (0, m.jsx)(`button`, { className: `aa-btn aa-btn--gold`, type: `submit`, "aria-label": e2("m11.search", "Search"), children: /* @__PURE__ */ p.createElement("svg", { width: "20", height: "20", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "2" }, /* @__PURE__ */ p.createElement("circle", { cx: "10", cy: "10", r: "7" }), /* @__PURE__ */ p.createElement("path", { d: "M15 15l6 6" })) })] })] }), (0, m.jsxs)(`div`, { className: `st-hero-bal`, children: [(0, m.jsx)(`span`, { className: `aa-stat-lbl`, children: e2(`m11.balance`, `Your balance`) }), (0, m.jsx)(`strong`, { className: `aa-num`, children: _2 ? /* @__PURE__ */ p.createElement("span", { className: "balance-coin" }, /* @__PURE__ */ p.createElement("img", { width: "26", height: "26", src: "/assets/bac-coin.webp?v=13", alt: "BAC" }), Number(_2.balance).toLocaleString(void 0, { maximumFractionDigits: 2 })) : (0, m.jsx)(`span`, { className: `aa-skel`, style: { width: 90, height: 22, display: `inline-block` } }) }), (0, m.jsx)(i, { className: `aa-btn aa-btn--sm aa-btn--outline`, to: `/user/shop`, children: e2(`m11.buyBac`, `Buy BAC`) })] })] }), (0, m.jsx)(d, {}), k?.announcement ? (0, m.jsx)(`div`, { className: `aa-card aa-card--tint st-note`, children: k.announcement }) : null, k && !k.checkout_enabled ? (0, m.jsx)(`div`, { className: `aa-card st-note st-note--warn`, children: k.closed_message }) : null, x ? (0, m.jsx)(`div`, { className: `aa-error`, role: `alert`, children: x }) : null, (0, m.jsxs)(`section`, { className: `st-games`, "aria-label": e2(`m11.games`, `Games & categories`), children: [(0, m.jsxs)(`button`, { type: `button`, "aria-pressed": !T.category, className: `st-game${T.category ? `` : ` is-on`}`, onClick: () => D({ category: null }), children: [(0, m.jsx)(`span`, { className: "store-grid-icon", "aria-hidden": true }), (0, m.jsx)(`span`, { children: e2(`m11.all`, `All`) })] }), A.map((e3) => (0, m.jsxs)(`button`, { type: `button`, "aria-pressed": T.category === e3.slug, className: `st-game${T.category === e3.slug ? ` is-on` : ``}`, onClick: () => D({ category: T.category === e3.slug ? null : e3.slug }), children: [(0, m.jsx)(f, { src: e3.icon, alt: e3.name }), (0, m.jsx)(`span`, { children: e3.name })] }, e3.id))] }), (0, m.jsxs)(Filters, { active: E, children: [(0, m.jsxs)(`select`, { className: `aa-input`, value: T.type || ``, onChange: (e3) => D({ type: e3.target.value || null }), "aria-label": e2(`m11.type`, `Type`), children: [(0, m.jsx)(`option`, { value: ``, children: e2(`m11.allTypes`, `All types`) }), g.map((t3) => (0, m.jsx)(`option`, { value: t3, children: e2(`m11.type.${t3}`, t3) }, t3))] }), (0, m.jsx)(`select`, { className: `aa-input`, value: T.sort, onChange: (e3) => D({ sort: e3.target.value }), "aria-label": e2(`m11.sort`, `Sort`), children: h.map((t3) => (0, m.jsx)(`option`, { value: t3, children: e2(`m11.sort.${t3}`, t3) }, t3)) }), (0, m.jsxs)(`label`, { className: `st-check`, children: [(0, m.jsx)(`input`, { type: `checkbox`, checked: !!T.deals, onChange: (e3) => D({ deals: e3.target.checked ? `1` : null }) }), ` `, e2(`m11.onlyDeals`, `Deals`)] }), (0, m.jsxs)(`label`, { className: `st-check`, children: [(0, m.jsx)(`input`, { type: `checkbox`, checked: !!T.available, onChange: (e3) => D({ available: e3.target.checked ? `1` : null }) }), ` `, e2(`m11.inStock`, `In stock`)] }), (0, m.jsxs)(`label`, { className: `st-check`, children: [(0, m.jsx)(`input`, { type: `checkbox`, checked: !!T.affordable, onChange: (e3) => D({ affordable: e3.target.checked ? `1` : null }) }), ` `, e2(`m11.affordable`, `I can afford`)] }), E ? (0, m.jsx)(`button`, { type: `button`, className: `aa-btn aa-btn--xs aa-btn--ghost`, onClick: () => {
    w(``), n2(new URLSearchParams(), { replace: true });
  }, children: e2(`m11.clear`, `Clear filters`) }) : null] }), !E && _2 && _2.deals.length > 0 ? (0, m.jsxs)(`section`, { className: `aa-section`, children: [(0, m.jsxs)(`div`, { className: `aa-section-head`, children: [(0, m.jsx)(`h2`, { className: `aa-h2`, children: e2(`m11.deals`, `Limited offers`) }), (0, m.jsx)(`button`, { type: `button`, className: `aa-btn aa-btn--xs aa-btn--ghost`, onClick: () => D({ deals: `1` }), children: e2(`m11.seeAll`, `See all`) })] }), (0, m.jsx)(`div`, { className: `st-rail`, children: _2.deals.map((e3) => (0, m.jsx)(Pack, { wish, p: e3, showSold: k?.show_sold_count }, e3.id)) })] }) : null, (0, m.jsxs)(`section`, { className: `aa-section`, children: [(0, m.jsxs)(`div`, { className: `aa-section-head`, children: [(0, m.jsx)(`h2`, { className: `aa-h2`, children: E ? e2(`m11.results`, `Results`) : e2(`m11.allProducts`, `All products`) }), y ? (0, m.jsx)(`small`, { className: `aa-muted`, children: e2(`m11.countN`, `{n} products`, { n: y.total }) }) : null] }), y ? y.results.length === 0 ? (0, m.jsx)(l, { title: e2(`m11.noResults`, `Nothing matches`), hint: e2(`m11.noResultsHint`, `Try another game or clear the filters.`) }) : (0, m.jsxs)(m.Fragment, { children: [(0, m.jsx)(`div`, { className: `st-grid`, children: y.results.map((e3,index) => (0, m.jsx)(Pack, { firstRow:index<5, wish, p: e3, showSold: k?.show_sold_count }, e3.id)) }), y.lastPage > 1 ? (0, m.jsxs)(`div`, { className: `st-pager`, children: [(0, m.jsx)(`button`, { type: `button`, className: `aa-btn aa-btn--sm aa-btn--outline`, disabled: y.page <= 1, onClick: () => D({ page: String(y.page - 1) }), children: e2(`m11.prev`, `Previous`) }), (0, m.jsxs)(`span`, { className: `aa-muted`, children: [y.page, ` / `, y.lastPage] }), (0, m.jsx)(`button`, { type: `button`, className: `aa-btn aa-btn--sm aa-btn--outline`, disabled: y.page >= y.lastPage, onClick: () => D({ page: String(y.page + 1) }), children: e2(`m11.next`, `Next`) })] }) : null] }) : (0, m.jsx)(`div`, { className: `st-grid`, children: Array.from({ length: 8 }).map((e3, t3) => (0, m.jsxs)(`div`, { className: `aa-card st-tile st-tile--skel`, children: [(0, m.jsx)(`div`, { className: `aa-skel`, style: { aspectRatio: `16/10` } }), (0, m.jsx)(`div`, { className: `aa-skel`, style: { height: 14, margin: 12 } })] }, t3)) })] }), !E && _2 && k?.show_recent_feed && _2.feed.length > 0 ? (0, m.jsxs)(`section`, { className: `aa-section`, children: [(0, m.jsx)(`h2`, { className: `aa-h2`, children: e2(`m11.recent`, `Recently bought`) }), (0, m.jsx)(`ul`, { className: `aa-list st-feed`, children: _2.feed.slice(0, 8).map((t3, n3) => (0, m.jsxs)(`li`, { className: `aa-list-item`, children: [(0, m.jsxs)(`span`, { children: [(0, m.jsx)(`strong`, { children: t3.who }), ` `, e2(`m11.bought`, `bought`), ` `, t3.quantity > 1 ? `${t3.quantity}\xD7 ` : ``, t3.item, ` \xB7 `, t3.product] }), (0, m.jsx)(`small`, { className: `aa-muted`, children: t3.at ? new Date(t3.at).toLocaleString() : `` })] }, n3)) })] }) : null] });
}
function useWishlist(enabled, error) {
  const [ids, set] = p.useState(null), [pending, mark] = p.useState([]);
  p.useEffect(() => {
    if (!enabled) return;
    let alive = true;
    o.wishlist().then((items) => {
      if (alive) set(items.map((item) => item.id));
    }).catch(() => {
      if (alive) error("Wishlist unavailable. Reload to retry.");
    });
    return () => {
      alive = false;
    };
  }, [enabled]);
  if (!enabled || !ids) return null;
  return { ids, pending, async toggle(id) {
    if (pending.includes(id)) return;
    const add = !ids.includes(id);
    mark((old) => [...old, id]);
    try {
      await o.wish(id, add);
      set((old) => add ? [...old, id] : old.filter((i2) => i2 !== id));
    } catch {
      error("Could not update wishlist. Please try again.");
    } finally {
      mark((old) => old.filter((i2) => i2 !== id));
    }
  } };
}
const Tile = u;
function loadFirstArt(node) {
  const img = node?.querySelector(".st-tile-media img");
  if (img) img.loading = "eager";
}
function Pack({ wish, firstRow, ...props }) {
  const { id, name } = props.p, saved = wish?.ids.includes(id);
  const qty = name.match(/([0-9,]+)\s*(UC|CP|VP|Diamonds?)/i);
  const amount = Number(qty?.[1].replaceAll(",", ""));
  const demo = props.p.slug?.startsWith("local-demo-");
  const tier = [60, 86, 80, 100, 475].includes(amount) ? 1 : [325, 172, 420, 310, 1e3].includes(amount) ? 2 : [660, 257, 880, 520, 2050].includes(amount) ? 3 : 4;
  return /* @__PURE__ */ p.createElement("div", { className: "pack", ref:firstRow ? loadFirstArt : undefined }, /* @__PURE__ */ p.createElement(Tile, { ...props }), demo && qty && /* @__PURE__ */ p.createElement(Art, { tier, unit: qty[2], ml: name.startsWith("Mobile Legends") }), wish && /* @__PURE__ */ p.createElement("button", { className: "pack-heart", type: "button", "aria-label": "Wishlist \xB7 " + name, "aria-pressed": saved, disabled: wish.pending.includes(id), onClick: () => wish.toggle(id) }, /* @__PURE__ */ p.createElement("svg", { width: "19", height: "19", viewBox: "0 0 24 24", stroke: "currentColor", strokeWidth: "2", fill: saved ? "currentColor" : "none" }, /* @__PURE__ */ p.createElement("path", { d: "M12 21 3 12C-2 6 6-1 12 6c6-7 14 0 9 6Z" }))));
}
function Filters({ children, active }) {
  const ref = p.useRef(null);
  const [mobile, set] = p.useState(() => matchMedia("(max-width:700px)").matches);
  p.useEffect(() => {
    const query = matchMedia("(max-width:700px)"), change = () => set(query.matches);
    query.addEventListener("change", change);
    return () => query.removeEventListener("change", change);
  }, []);
  const fields = /* @__PURE__ */ p.createElement("div", { className: "st-filters" }, children);
  if (!mobile) return fields;
  return /* @__PURE__ */ p.createElement("div", null, /* @__PURE__ */ p.createElement("button", { className: "aa-btn aa-btn--outline store-filter-trigger", "aria-haspopup":"dialog", onClick: () => ref.current.showModal() }, "Filters & sort ", active ? "\u2022" : ""), /* @__PURE__ */ p.createElement("dialog", { className: "pack-sheet", "aria-label": "Filters and sorting", ref, onClick: (event) => {
    if (event.target === ref.current) ref.current.close();
  } }, /* @__PURE__ */ p.createElement("section", null, /* @__PURE__ */ p.createElement("strong", null, "Filters & sort"), fields, /* @__PURE__ */ p.createElement("button", { className: "aa-btn aa-btn--primary", onClick: () => ref.current.close() }, "Show products"))));
}
function Art({ tier, unit, ml }) {
  const gem = unit === "Diamonds";
  const hue = gem ? ml ? 265 : 191 : { UC: 39, VP: 345, CP: 22 }[unit] || 42;
  const pieces = [[], [[100, 64, 1.22]], [[74, 54, 0.93], [121, 72, 1.02]], [[59, 71, 0.81], [141, 71, 0.81], [100, 53, 1.15]], [[100, 38, 0.83], [54, 68, 0.82], [146, 68, 0.82], [100, 78, 1]]][tier];
  return /* @__PURE__ */ p.createElement("svg", { className: "catalog-art", "aria-hidden": "true", viewBox: "0 0 200 125", style: { "--h": hue } }, /* @__PURE__ */ p.createElement("g", { fill: "none", stroke: "white", opacity: ".22" }, /* @__PURE__ */ p.createElement("ellipse", { cx: "100", cy: "99", rx: "84", ry: "17" }), /* @__PURE__ */ p.createElement("ellipse", { cx: "100", cy: "99", rx: "73", ry: "13" }), /* @__PURE__ */ p.createElement("path", { d: "M0 76L113 0M136 125L200 68M0 83L122 0" })), pieces.map(([x, y, z], j) => /* @__PURE__ */ p.createElement("g", { key: j, transform: "translate(" + x + " " + y + ") scale(" + z + ")", strokeLinejoin: "round" }, gem ? /* @__PURE__ */ p.createElement("g", { stroke: "white", strokeWidth: ".6" }, /* @__PURE__ */ p.createElement("path", { d: "M-36 -9L-19 -28H19L36 -9 0 32Z", fill: "var(--deep)" }), /* @__PURE__ */ p.createElement("path", { d: "M-36 -9L-19 -28H19L36 -9Z", fill: "var(--shine)" }), /* @__PURE__ */ p.createElement("path", { d: "M-15 -9L0 32 15 -9 0 -28Z", fill: "var(--mid)" }), /* @__PURE__ */ p.createElement("path", { d: "M0 32L15 -9H0Z", fill: "var(--shine)" }), /* @__PURE__ */ p.createElement("path", { d: "M-36 -9L-19 -28 -15 -9Z", fill: "white" })) : /* @__PURE__ */ p.createElement("g", null, /* @__PURE__ */ p.createElement("circle", { r: "32", cy: "3", fill: "var(--deep)", stroke: "var(--mid)" }), /* @__PURE__ */ p.createElement("circle", { r: "31", fill: "var(--mid)", stroke: "var(--shine)", strokeWidth: "2" }), /* @__PURE__ */ p.createElement("circle", { r: "25", fill: "var(--deep)", stroke: "var(--shine)", strokeWidth: "2", strokeDasharray: "2 2" }), /* @__PURE__ */ p.createElement("path", { d: "M-23 6A24 24 0 0 1 18 -16Z", fill: "#ffffff30" }), /* @__PURE__ */ p.createElement("text", { textAnchor: "middle", y: "7", fontSize: "19", fontWeight: "900", fill: "white" }, unit)))), /* @__PURE__ */ p.createElement("path", { fill: "white", d: "M39 21l2 8 8 2-8 2-2 8-2-8-8-2 8-2zM166 78l2 6 6 2-6 2-2 6-2-6-6-2 6-2z" }));
}
export {
  _ as StoreHomePage
};
