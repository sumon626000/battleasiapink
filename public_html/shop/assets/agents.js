import { i as react } from "./react-BXM82Vr3.js";
import { j as request } from "./index-BmIxVlxY.js";
const R = react();
function Sales({ bn }) {
  const [data, set] = R.useState(null), [error, fail] = R.useState(""), [busy, lock] = R.useState(false);
  const tr = (en, bd) => bn ? bd : en;
  const seq = R.useRef(0);
  async function load(page = 0) {
    const id = ++seq.current;
    lock(true);
    fail("");
    try {
      const res = await request("/api/v2/wallet/agent" + (page ? "?report=1&page=" + page : ""));
      if (id === seq.current) set(res.data ?? res);
    } catch (e) {
      if (id === seq.current) {
        set((old) => old?.agent ? { agent: old.agent } : null);
        fail(tr("Report unavailable", "\u09B0\u09BF\u09AA\u09CB\u09B0\u09CD\u099F \u09AA\u09BE\u0993\u09DF\u09BE \u09AF\u09BE\u099A\u09CD\u099B\u09C7 \u09A8\u09BE"));
      }
    } finally {
      if (id === seq.current) lock(false);
    }
  }
  R.useEffect(() => {
    load();
    return () => {
      seq.current++;
    };
  }, []);
  const a = data?.agent, h = data?.history;
  if (!a) return null;
  return /* @__PURE__ */ R.createElement("details", { className: "agent-box", onToggle: (e) => {
    if (e.currentTarget.open) load(1);
    else {
      seq.current++;
      lock(false);
      set({ agent: a });
    }
  } }, /* @__PURE__ */ R.createElement("summary", null, tr("Agent dashboard", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09A1\u09CD\u09AF\u09BE\u09B6\u09AC\u09CB\u09B0\u09CD\u09A1"), /* @__PURE__ */ R.createElement("span", null, a.business, " \xB7 ", a.country)), /* @__PURE__ */ R.createElement("div", { className: "agent-content", "aria-busy": busy }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, tr("Agent code", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u0995\u09CB\u09A1"), " \xB7 ", a.code), /* @__PURE__ */ R.createElement("button", { type: "button", className: "aa-btn aa-btn--outline", disabled: busy, onClick: () => load(1) }, tr("Refresh", "\u09B0\u09BF\u09AB\u09CD\u09B0\u09C7\u09B6"))), error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), busy && /* @__PURE__ */ R.createElement("p", { role: "status" }, tr("Loading\u2026", "\u09B2\u09CB\u09A1 \u09B9\u099A\u09CD\u099B\u09C7\u2026")), h && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("div", { className: "agent-metrics" }, [["completed", tr("Completed", "\u09B8\u09AE\u09CD\u09AA\u09A8\u09CD\u09A8")], ["pending", tr("Pending", "\u0985\u09AA\u09C7\u0995\u09CD\u09B7\u09AE\u09BE\u09A3")], ["rejected", tr("Rejected", "\u09AC\u09BE\u09A4\u09BF\u09B2")]].map(([k, label]) => /* @__PURE__ */ R.createElement("div", { key: k }, label, /* @__PURE__ */ R.createElement("strong", null, data.sales[k]?.orders || 0), Number(data.sales[k]?.bac || 0).toLocaleString(), " BAC"))), /* @__PURE__ */ R.createElement("strong", null, tr("Pack history", "\u09AA\u09CD\u09AF\u09BE\u0995\u09C7\u09B0 \u0987\u09A4\u09BF\u09B9\u09BE\u09B8"), " \xB7 ", h.total), !h.total && /* @__PURE__ */ R.createElement("p", null, tr("Orders using your agent code will appear here.", "\u0986\u09AA\u09A8\u09BE\u09B0 \u0995\u09CB\u09A1 \u09A6\u09BF\u09DF\u09C7 \u0995\u09B0\u09BE \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u098F\u0996\u09BE\u09A8\u09C7 \u09A6\u09C7\u0996\u09BE \u09AF\u09BE\u09AC\u09C7\u0964")), h.data.map((o) => /* @__PURE__ */ R.createElement("div", { className: "agent-line", key: o.id }, /* @__PURE__ */ R.createElement("span", null, "#", o.id, " \xB7 ", new Date(o.created_at).toLocaleDateString(bn ? "bn-BD" : "en-GB")), /* @__PURE__ */ R.createElement("span", null, bn ? { completed: "\u09B8\u09AE\u09CD\u09AA\u09A8\u09CD\u09A8", pending: "\u0985\u09AA\u09C7\u0995\u09CD\u09B7\u09AE\u09BE\u09A3", rejected: "\u09AC\u09BE\u09A4\u09BF\u09B2" }[o.status] : o.status), /* @__PURE__ */ R.createElement("b", null, o.coin_amount, " BAC"))), h.last_page > 1 && /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, [-1, 1].map((n) => /* @__PURE__ */ R.createElement("button", { type: "button", key: n, className: "aa-btn aa-btn--outline", disabled: busy || h.current_page + n < 1 || h.current_page + n > h.last_page, onClick: () => load(h.current_page + n) }, n < 0 ? tr("Previous", "\u0986\u0997\u09C7\u09B0") : tr("Next", "\u09AA\u09B0\u09C7\u09B0"))))), /* @__PURE__ */ R.createElement("small", null, tr("Pack totals exclude commission. Direct trading is disabled.", "\u09AA\u09CD\u09AF\u09BE\u0995\u09C7\u09B0 \u09AE\u09CB\u099F \u09AA\u09B0\u09BF\u09AE\u09BE\u09A3\u09C7 \u0995\u09AE\u09BF\u09B6\u09A8 \u0985\u09A8\u09CD\u09A4\u09B0\u09CD\u09AD\u09C1\u0995\u09CD\u09A4 \u09A8\u09DF\u0964 \u09B8\u09B0\u09BE\u09B8\u09B0\u09BF \u0995\u09C7\u09A8\u09BE\u09AC\u09C7\u099A\u09BE \u09AC\u09A8\u09CD\u09A7\u0964"))));
}
const api = async (admin, path, body) => {
  const options = body ? { method: "POST", body: JSON.stringify(body) } : {};
  if (admin && body) options.idempotencyKey = key();
  const res = await request((admin ? "/api/v3/wallet/agents" : "/api/v2/wallet/agent") + path, options);
  return res.data ?? res;
};
const fields = (form) => Object.fromEntries(new FormData(form));
const Btn = ({ children, ...props }) => /* @__PURE__ */ R.createElement("button", { type: "button", className: "aa-btn aa-btn--outline", ...props }, children);
function Pager({ list, change }) {
  return list?.last_page > 1 ? /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement(Btn, { disabled: !list.prev_page_url, onClick: () => change(list.current_page - 1) }, "\u2190"), list.current_page, " / ", list.last_page, /* @__PURE__ */ R.createElement(Btn, { disabled: !list.next_page_url, onClick: () => change(list.current_page + 1) }, "\u2192")) : null;
}
function OrderAlerts({ rows }) {
  const last = R.useRef(/* @__PURE__ */ new Map());
  const [notice, setNotice] = R.useState("");
  R.useEffect(() => {
    const changes = [];
    for (const row of rows) {
      const prev = last.current.get(row.id);
      if (!prev) continue;
      if (prev.status !== row.status) changes.push("#" + row.id + " \xB7 " + row.status);
      if (+row.unread > +prev.unread) changes.push("#" + row.id + " \xB7 " + row.unread + " unread");
    }
    last.current = new Map(rows.map((row) => [row.id, row]));
    if (changes.length) setNotice(changes.join(" / "));
  }, [rows]);
  return /* @__PURE__ */ R.createElement("div", { role: "status" }, notice && /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, notice), /* @__PURE__ */ R.createElement(Btn, { onClick: () => setNotice("") }, "Dismiss")));
}
function Desk({ initialOrder = 0, initialAmount = "", quote, initialSide = "buy", admin = false, customer = false, id, bn = false, refresh, tab = "", queue = "", applicationStatus = "" }) {
  const [data, set] = R.useState(null), [error, fail] = R.useState(""), [busy, lock] = R.useState(false), [page, go] = R.useState(1), [oid, select] = R.useState(initialOrder);
  const tr = (en, bd) => bn ? bd : en;
  const dashboard = !!tab && tab !== "account";
  const showOrders = tab !== "account" && tab !== "home";
  const [autoLang, setLang] = R.useState("");
  const logRef = R.useRef(null);
  const typed = R.useRef(0), seq = R.useRef(0), pin = R.useRef();
  const [qty, setQty] = R.useState(initialAmount), [direction, setDirection] = R.useState(initialSide), [review, reviewing] = R.useState(false);
  async function load() {
    const n = ++seq.current;
    const log = logRef.current, bottom = log?.getBoundingClientRect().bottom;
    const viewed = log && bottom > 0 && bottom <= innerHeight && log.scrollHeight - log.clientHeight - log.scrollTop < 24 && document.hasFocus() && !document.hidden;
    try {
      const d = await api(admin, "/desk?queue=" + encodeURIComponent(queue) + "&tab=" + encodeURIComponent(tab) + "&delivered=" + (log?.dataset.last || 0) + "&viewing=" + Number(!!viewed) + "&through=" + (viewed ? log.dataset.last || 0 : 0) + "&agent_id=" + id + "&page=" + page + (oid ? "&order_id=" + oid : ""));
      if (n === seq.current) {
        set(d);
        fail((previous) => previous.startsWith("Refresh failed") ? "" : previous);
      }
    } catch (e) {
      if (n === seq.current) {
        fail("Refresh failed \xB7 " + e.message);
      }
    }
  }
  R.useEffect(() => {
    load();
    const timer = setInterval(() => {
      if (!document.hidden) load();
    }, oid ? 2500 : 8e3);
    return () => {
      seq.current++;
      clearInterval(timer);
    };
  }, [id, page, oid]);
  async function submitAge(e) {
    e.preventDefault();
    const body = fields(e.currentTarget);
    lock(true);
    fail("");
    try {
      await request("/api/v2/users/me/kyc", { method: "POST", body: JSON.stringify(body) });
      await load();
    } catch (err) {
      fail(err.message || "Submission failed");
    } finally {
      lock(false);
    }
  }
  async function send(action2, extra = {}, form) {
    if (busy) return;
    lock(true);
    fail("");
    try {
      if (data?.pinRequired && ["create", "release", "requestSettlement"].includes(action2)) {
        extra.walletPin = pin.current?.value || "";
        if (action2 === "requestSettlement" && !extra.walletPin.trim()) {
          pin.current?.focus();
          fail(tr("Enter your wallet PIN.", "\u0993\u09DF\u09BE\u09B2\u09C7\u099F PIN \u09A6\u09BF\u09A8\u0964"));
          return;
        }
        if (pin.current) pin.current.value = "";
      }
      const res = await api(admin, "/desk", { ...extra, agent_id: id, order_id: oid || null, action: action2 });
      form?.reset();
      if (res.id) {
        set(null);
        go(1);
        select(res.id);
      } else await load();
      if (customer && refresh) refresh();
    } catch (e) {
      fail(e.message || "Please retry");
    } finally {
      lock(false);
    }
  }
  const live = useAgentRelay(data?.channel, load);
  async function postMessage(e) {
    e.preventDefault();
    const form = e.currentTarget, body = fields(form), file = body.file;
    delete body.file;
    if (!body.body?.trim()) return fail(tr("Enter a message.", "\u09AC\u09BE\u09B0\u09CD\u09A4\u09BE \u09B2\u09BF\u0996\u09C1\u09A8\u0964"));
    if (file?.size) {
      if (!form.querySelector(".chat-file img")?.naturalWidth) return fail(tr("Wait for a valid preview.", "\u099B\u09AC\u09BF\u09B0 \u09AA\u09CD\u09B0\u09BF\u09AD\u09BF\u0989\u09DF\u09C7\u09B0 \u099C\u09A8\u09CD\u09AF \u0985\u09AA\u09C7\u0995\u09CD\u09B7\u09BE \u0995\u09B0\u09C1\u09A8\u0964"));
      if (file.size > 1048576) return fail("Maximum image size is 1 MB.");
      try {
        const reader = new FileReader();
        body.image = await new Promise((resolve, reject) => {
          reader.onload = () => resolve(reader.result.split(",")[1]);
          reader.onerror = reject;
          reader.readAsDataURL(file);
        });
      } catch {
        return fail("Image cannot be read.");
      }
    }
    send("message", body, form);
  }
  const orders = tab === "account" ? null : data?.orders, o = data?.selected?.id === oid ? data.selected : null, inc = data?.income;
  const payer = o && customer === (o.side === "buy");
  const action = (k, label, reason = false) => /* @__PURE__ */ R.createElement(Btn, { "data-action": k, disabled: busy, onClick: () => {
    const note = reason ? prompt("Reason visible to both parties") : null;
    if (reason && !note) return;
    if (confirm(label + " \xB7 #" + oid + "?")) send(k, reason ? { reason: note } : {});
  } }, label);
  function download() {
    const csv = ["ID,Side,Test BAC,Status,Commission BAC,Settled", ...orders.data.map((x) => [x.id, x.side, x.amount, x.status, x.status === "completed" ? x.commission_units / 1e4 : 0, !!x.settled_at].join(","))].join("\n");
    const a = document.createElement("a");
    a.href = URL.createObjectURL(new Blob([csv], { type: "text/csv" }));
    a.download = "trial-orders-" + page + ".csv";
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 2e3);
  }
  return /* @__PURE__ */ R.createElement("div", { className: "ad-stack" }, error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), !dashboard && data?.security && /* @__PURE__ */ R.createElement("details", { className: "account-check-panel", open: tab !== "account" || applicationStatus !== "sandbox" }, /* @__PURE__ */ R.createElement("summary", null, tr("Account security", "\u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F \u09B8\u09C1\u09B0\u0995\u09CD\u09B7\u09BE")), /* @__PURE__ */ R.createElement("section", { className: "ad-stack" }, /* @__PURE__ */ R.createElement("div", { className: "agent-checks" }, [["email", tr("Email", "\u0987\u09AE\u09C7\u0987\u09B2")], ["phone", tr("Phone", "\u09AB\u09CB\u09A8")], ["twoFactor", "2FA"], ["walletPin", "Wallet PIN"], ["country", tr("Country", "\u09A6\u09C7\u09B6")]].map(([k, label]) => /* @__PURE__ */ R.createElement("span", { key: k, "data-check": data.security[k] ? "ready" : "missing" }, data.security[k] ? "\u2713" : "\u25CB", " ", label)), /* @__PURE__ */ R.createElement("span", null, "KYC \xB7 ", data.security.kyc)), !data.accessReady && /* @__PURE__ */ R.createElement("small", null, tr("Access requires verified account details, an active PIN, 2FA and admin approval.", "\u09AA\u09CD\u09B0\u09AC\u09C7\u09B6\u09C7\u09B0 \u099C\u09A8\u09CD\u09AF \u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F \u09AF\u09BE\u099A\u09BE\u0987, \u09B8\u0995\u09CD\u09B0\u09BF\u09DF PIN, 2FA \u0993 \u0985\u09CD\u09AF\u09BE\u09A1\u09AE\u09BF\u09A8 \u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09A8 \u09A6\u09B0\u0995\u09BE\u09B0\u0964")), ["none", "rejected"].includes(data.security.kyc) && /* @__PURE__ */ R.createElement("form", { onSubmit: submitAge }, /* @__PURE__ */ R.createElement("label", null, tr("Date of birth \xB7 18+", "\u099C\u09A8\u09CD\u09AE\u09A4\u09BE\u09B0\u09BF\u0996 \xB7 \u09E7\u09EE+"), /* @__PURE__ */ R.createElement("input", { name: "dateOfBirth", className: "aa-input", required: true, type: "date" })), /* @__PURE__ */ R.createElement(Btn, { type: "submit", disabled: busy }, tr("Submit for age review", "\u09AC\u09DF\u09B8 \u09AF\u09BE\u099A\u09BE\u0987\u09DF\u09C7\u09B0 \u099C\u09A8\u09CD\u09AF \u09AA\u09BE\u09A0\u09BE\u09A8"))), !["sandbox", "suspended", "frozen", "rejected"].includes(applicationStatus) && ["pending", "approved"].includes(data.security.kyc) && /* @__PURE__ */ R.createElement(Identity, { bn, id, status: data.security.identity, refresh: load }), /* @__PURE__ */ R.createElement("details", null, /* @__PURE__ */ R.createElement("summary", null, tr("Recent sign-ins", "\u09B8\u09BE\u09AE\u09CD\u09AA\u09CD\u09B0\u09A4\u09BF\u0995 \u09B2\u0997\u0987\u09A8")), data.logins.length === 0 && /* @__PURE__ */ R.createElement("small", null, tr("No sign-in history", "\u09B2\u0997\u0987\u09A8 \u0987\u09A4\u09BF\u09B9\u09BE\u09B8 \u09A8\u09C7\u0987")), data.logins.map((l, i) => /* @__PURE__ */ R.createElement("p", { key: i }, l.created_at, " \xB7 ", [l.browser, l.os, l.country].filter(Boolean).join(" \xB7 "), " \xB7 ", Number(l.success) ? tr("Successful", "\u09B8\u09AB\u09B2") : tr("Incomplete", "\u0985\u09B8\u09AE\u09CD\u09AA\u09C2\u09B0\u09CD\u09A3")))))), dashboard && !data && !error && /* @__PURE__ */ R.createElement("p", { role: "status" }, "Loading\u2026"), dashboard && data && !orders && /* @__PURE__ */ R.createElement("strong", null, "Access restricted. Check account security in Shop."), /* @__PURE__ */ R.createElement("div", { className: o && showOrders ? "ad-split" : "ad-pass" }, orders && /* @__PURE__ */ R.createElement(R.Fragment, null, !dashboard && /* @__PURE__ */ R.createElement("strong", { className: "ad-notice" }, tr("Sandbox only \xB7 No real BAC or money. Never send funds.", "\u09B6\u09C1\u09A7\u09C1 \u09AA\u09B0\u09C0\u0995\u09CD\u09B7\u09BE \xB7 \u0986\u09B8\u09B2 BAC \u09A8\u09DF\u0964 \u099F\u09BE\u0995\u09BE \u09AA\u09BE\u09A0\u09BE\u09AC\u09C7\u09A8 \u09A8\u09BE\u0964")), /* @__PURE__ */ R.createElement("div", { className: dashboard && inc && ["home", "income"].includes(tab) ? "ad-summary" : "ad-pass" }, dashboard && inc && ["home", "income"].includes(tab) && /* @__PURE__ */ R.createElement("section", { className: "ad-stack" }, /* @__PURE__ */ R.createElement(Portfolio, { data, tab, bn })), !dashboard && inc && /* @__PURE__ */ R.createElement("div", { className: "agent-metrics" }, [["Available", data.stock], ["Reserved", data.reserved], ["Disputed", data.disputes], ["Volume", inc.volume || 0], ["Commission", inc.units / 1e4], ["Unsettled", inc.unpaid / 1e4]].map(([k, v]) => /* @__PURE__ */ R.createElement("div", { key: k }, k, /* @__PURE__ */ R.createElement("strong", null, v)))), inc && data.periods && (!dashboard || ["income", "home"].includes(tab)) && /* @__PURE__ */ R.createElement(Revenue, { data, bn })), showOrders && /* @__PURE__ */ R.createElement("div", { className: customer && !oid ? "ad-stack trade-workspace" : "ad-stack" }, data.pinRequired && (customer && !oid || o?.status === "paid" && !payer) && /* @__PURE__ */ R.createElement("label", null, "Wallet PIN", /* @__PURE__ */ R.createElement("input", { ref: pin, type: "password", autoComplete: "off", inputMode: "numeric", className: "aa-input" })), customer && !oid && /* @__PURE__ */ R.createElement("form", { className: "trade-ticket", onChange: () => reviewing(false), onSubmit: (e) => {
    e.preventDefault();
    const f = e.currentTarget;
    if (!review) {
      reviewing(true);
      return;
    }
    reviewing(false);
    send("create", { ...fields(f), request_id: crypto.randomUUID() }, f);
  } }, /* @__PURE__ */ R.createElement("h2", null, tr("Test order", "\u099F\u09C7\u09B8\u09CD\u099F \u0985\u09B0\u09CD\u09A1\u09BE\u09B0")), /* @__PURE__ */ R.createElement("input", { type: "hidden", name: "side", value: direction }), /* @__PURE__ */ R.createElement("div", { className: "trade-side" }, (data.canSell ? ["buy", "sell"] : ["buy"]).map((side) => /* @__PURE__ */ R.createElement("button", { type: "button", key: side, disabled: busy || !(side === "buy" ? data.canBuy : data.canSell), "aria-pressed": direction === side, onClick: () => {
    setDirection(side);
    reviewing(false);
  } }, side === "buy" ? tr("Buy BAC", "BAC \u0995\u09BF\u09A8\u09C1\u09A8") : tr("Sell BAC", "BAC \u09AC\u09BF\u0995\u09CD\u09B0\u09BF \u0995\u09B0\u09C1\u09A8")))), /* @__PURE__ */ R.createElement(Destination, { key: direction, sell: direction === "sell", methods: data.payoutMethods, bn, reset: () => reviewing(false) }), /* @__PURE__ */ R.createElement("label", null, tr("Amount \xB7 Test BAC", "\u09AA\u09B0\u09BF\u09AE\u09BE\u09A3 \xB7 \u099F\u09C7\u09B8\u09CD\u099F BAC"), /* @__PURE__ */ R.createElement("input", { className: "aa-input", type: "number", required: true, placeholder: "0", inputMode: "numeric", value: qty, onChange: (e) => {
    setQty(e.target.value);
    reviewing(false);
  }, name: "amount", min: "1", max: data.cap || 4e5 })), qty > 0 && /* @__PURE__ */ R.createElement("div", { className: "ad-notice", "aria-live": "polite" }, /* @__PURE__ */ R.createElement("strong", null, direction === "buy" ? tr("Buy", "\u0995\u09BF\u09A8\u09C1\u09A8") : tr("Sell", "\u09AC\u09BF\u0995\u09CD\u09B0\u09BF"), " \xB7 ", qty, " BAC"), /* @__PURE__ */ R.createElement("div", null, tr("Test fee", "\u099F\u09C7\u09B8\u09CD\u099F \u09AB\u09BF"), " \xB7 0 BAC ", quote?.rate > 0 && /* @__PURE__ */ R.createElement(R.Fragment, null, " \xB7 ", tr("Total", "\u09AE\u09CB\u099F"), " \u2248 ", (qty / quote.rate).toFixed(2), " ", quote.currency)), /* @__PURE__ */ R.createElement("small", null, quote?.agents?.data.find((x) => x.id === id)?.methods, " \xB7 ", tr("Simulation only. Reserve test BAC, then use the order chat. Never send real funds.", "\u09B6\u09C1\u09A7\u09C1 \u09AA\u09B0\u09C0\u0995\u09CD\u09B7\u09BE\u0964 \u099F\u09C7\u09B8\u09CD\u099F BAC \u09B0\u09BF\u099C\u09BE\u09B0\u09CD\u09AD \u0995\u09B0\u09C7 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u099A\u09CD\u09AF\u09BE\u099F \u09AC\u09CD\u09AF\u09AC\u09B9\u09BE\u09B0 \u0995\u09B0\u09C1\u09A8\u0964 \u099F\u09BE\u0995\u09BE \u09AA\u09BE\u09A0\u09BE\u09AC\u09C7\u09A8 \u09A8\u09BE\u0964"))), /* @__PURE__ */ R.createElement(Btn, { className: "aa-btn aa-btn--primary", type: "submit", disabled: busy || !(direction === "buy" ? data.canBuy : data.canSell) }, review ? tr("Confirm reservation", "\u09A8\u09BF\u09B6\u09CD\u099A\u09BF\u09A4 \u0995\u09B0\u09C1\u09A8") : tr("Review order", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09A6\u09C7\u0996\u09C1\u09A8"))), /* @__PURE__ */ R.createElement("div", { className: customer && !oid ? "trade-history" : "ad-pass" }, /* @__PURE__ */ R.createElement(OrderChanges, { rows: orders.data }), /* @__PURE__ */ R.createElement("div", { className: "agent-line order-heading" }, oid > 0 ? /* @__PURE__ */ R.createElement(Btn, { onClick: () => {
    set(null);
    select(0);
  } }, "\u2190 ", tr("Orders", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0")) : /* @__PURE__ */ R.createElement("strong", null, tab === "chat" ? tr("Order chats", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u099A\u09CD\u09AF\u09BE\u099F") : tr("Orders", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0"), " \xB7 ", orders.total), /* @__PURE__ */ R.createElement("small", { className: "ad-pill", "data-online": live }, live ? tr("\u25CF Connected", "\u25CF \u09B8\u0982\u09AF\u09C1\u0995\u09CD\u09A4") : tr("Auto refresh", "\u09B8\u09CD\u09AC\u09DF\u0982\u0995\u09CD\u09B0\u09BF\u09DF \u0986\u09AA\u09A1\u09C7\u099F")), !customer && !oid && orders.total > 0 && /* @__PURE__ */ R.createElement(Btn, { onClick: download }, tr("CSV \xB7 Page", "CSV \xB7 \u09AA\u09C3\u09B7\u09CD\u09A0\u09BE"), " ", page)), !orders.total && /* @__PURE__ */ R.createElement("div", { className: "ad-notice desk-empty" }, /* @__PURE__ */ R.createElement("strong", null, tab === "chat" ? tr("No conversations yet", "\u098F\u0996\u09A8\u0993 \u0995\u09CB\u09A8\u09CB \u099A\u09CD\u09AF\u09BE\u099F \u09A8\u09C7\u0987") : tr("No orders yet", "\u098F\u0996\u09A8\u0993 \u0995\u09CB\u09A8\u09CB \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09A8\u09C7\u0987")), /* @__PURE__ */ R.createElement("span", null, tab === "chat" ? tr("Each order has its own chat. New conversations appear here.", "\u09AA\u09CD\u09B0\u09A4\u09BF\u099F\u09BF \u0985\u09B0\u09CD\u09A1\u09BE\u09B0\u09C7\u09B0 \u099A\u09CD\u09AF\u09BE\u099F \u098F\u0996\u09BE\u09A8\u09C7 \u09A6\u09C7\u0996\u09BE \u09AF\u09BE\u09AC\u09C7\u0964") : tr("New orders appear here automatically.", "\u09A8\u09A4\u09C1\u09A8 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u098F\u0996\u09BE\u09A8\u09C7 \u09A8\u09BF\u099C\u09C7 \u09A5\u09C7\u0995\u09C7\u0987 \u09A6\u09C7\u0996\u09BE \u09AF\u09BE\u09AC\u09C7\u0964"))), /* @__PURE__ */ R.createElement(OrderAlerts, { rows: orders.data }), !oid && orders.data.map((x) => /* @__PURE__ */ R.createElement(Btn, { key: x.id, className: "ad-order", onClick: () => {
    set(null);
    select(x.id);
  } }, /* @__PURE__ */ R.createElement("span", null, "#", x.id, " \xB7 ", customer ? x.side === "buy" ? tr("Buy", "\u0995\u09CD\u09B0\u09DF") : tr("Sell", "\u09AC\u09BF\u0995\u09CD\u09B0\u09DF") : x.side, +x.unread > 0 && /* @__PURE__ */ R.createElement("b", { className: "order-new" }, x.unread, " ", tr("new", "\u09A8\u09A4\u09C1\u09A8"))), /* @__PURE__ */ R.createElement("strong", null, tab === "chat" ? x.last_chat || tr("Start chat", "\u099A\u09CD\u09AF\u09BE\u099F \u09B6\u09C1\u09B0\u09C1 \u0995\u09B0\u09C1\u09A8") : tab === "income" ? (x.status === "completed" ? x.commission_units / 1e4 : 0) + " BAC" : x.amount + " BAC"), /* @__PURE__ */ R.createElement("span", { "data-state": x.status }, x.settled_at ? tr("Credited", "\u099C\u09AE\u09BE \u09B9\u09DF\u09C7\u099B\u09C7") : tab === "income" && x.status === "completed" && x.commission_units > 0 && !x.requested_at ? tr("Requestable", "\u0986\u09AC\u09C7\u09A6\u09A8\u09AF\u09CB\u0997\u09CD\u09AF") : x.status, x.requested_at && !x.settled_at ? " \xB7 " + tr("Requested", "\u0985\u09A8\u09C1\u09B0\u09CB\u09A7 \u0995\u09B0\u09BE \u09B9\u09DF\u09C7\u099B\u09C7") : "", " \u2192"))), !oid && /* @__PURE__ */ R.createElement(Pager, { list: orders, change: (p) => {
    select(0);
    go(p);
  } })), o && /* @__PURE__ */ R.createElement("div", { className: "ad-stack", key: "order-" + oid }, /* @__PURE__ */ R.createElement("div", { className: "order-strip" }, /* @__PURE__ */ R.createElement("strong", null, "#", oid), /* @__PURE__ */ R.createElement("span", { "data-state": o.status }, o.status), /* @__PURE__ */ R.createElement("b", null, o.amount, " BAC")), o.trial_method && /* @__PURE__ */ R.createElement("small", null, o.trial_method, " \xB7 ", tr("Simulation only", "\u09B6\u09C1\u09A7\u09C1 \u09AA\u09B0\u09C0\u0995\u09CD\u09B7\u09BE")), o.status === "reserved" && /* @__PURE__ */ R.createElement(TrialClock, { until: o.expires_at }), /* @__PURE__ */ R.createElement(Proof, { key: "proof-" + oid, o, send, busy, payer: !admin && payer, view: () => api(admin, "/desk", { agent_id: id, order_id: oid, action: "viewProof" }) }), /* @__PURE__ */ R.createElement(Btn, { onClick: () => printReport("Trial receipt #" + oid, [o.created_at, o.side + " \xB7 " + o.amount + " BAC", o.status, o.resolution || ""]) }, "Receipt \xB7 Print / PDF"), !customer && !admin && o.status === "completed" && /* @__PURE__ */ R.createElement("section", { className: "settlement-panel" }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, tr("Order commission", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u0995\u09AE\u09BF\u09B6\u09A8")), /* @__PURE__ */ R.createElement("span", { className: "market-stock" }, /* @__PURE__ */ R.createElement("img", { width: "21", height: "21", src: "/assets/bac-coin.webp?v=13", alt: "" }), (Number(o.commission_units || 0) / 1e4).toLocaleString(bn ? "bn-BD" : "en-US", { maximumFractionDigits: 4 }), " BAC")), o.settled_at ? /* @__PURE__ */ R.createElement("strong", { className: "settled" }, tr("Credited", "\u099C\u09AE\u09BE \u09B9\u09DF\u09C7\u099B\u09C7"), " \xB7 ", o.settled_at) : o.requested_at ? /* @__PURE__ */ R.createElement("span", null, tr("Awaiting admin approval", "\u0985\u09CD\u09AF\u09BE\u09A1\u09AE\u09BF\u09A8 \u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09A8\u09C7\u09B0 \u0985\u09AA\u09C7\u0995\u09CD\u09B7\u09BE\u09DF"), " \xB7 ", o.requested_at) : o.commission_units > 0 ? /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("small", null, tr("Admin approval credits your test commission wallet.", "\u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09A8\u09C7\u09B0 \u09AA\u09B0 \u0986\u09AA\u09A8\u09BE\u09B0 \u099F\u09C7\u09B8\u09CD\u099F \u0995\u09AE\u09BF\u09B6\u09A8 \u0993\u09DF\u09BE\u09B2\u09C7\u099F\u09C7 \u099C\u09AE\u09BE \u09B9\u09AC\u09C7\u0964")), data.pinRequired && /* @__PURE__ */ R.createElement("label", null, tr("Wallet PIN", "\u0993\u09DF\u09BE\u09B2\u09C7\u099F PIN"), /* @__PURE__ */ R.createElement("input", { ref: pin, type: "password", autoComplete: "off", inputMode: "numeric", className: "aa-input" })), action("requestSettlement", tr("Request settlement", "\u0995\u09AE\u09BF\u09B6\u09A8\u09C7\u09B0 \u0986\u09AC\u09C7\u09A6\u09A8"))) : /* @__PURE__ */ R.createElement("small", null, tr("No commission on this order.", "\u098F\u0987 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0\u09C7 \u0995\u09AE\u09BF\u09B6\u09A8 \u09A8\u09C7\u0987\u0964"))), admin && o.requested_at && !o.settled_at && /* @__PURE__ */ R.createElement("small", null, "Settlement requested \xB7 ", o.requested_at), admin && /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => send("moderate", { locked: !Number(o.chat_locked) }) }, Number(o.chat_locked) ? "Reopen chat" : "Pause chat"), Number(o.chat_locked) > 0 && /* @__PURE__ */ R.createElement("strong", null, "Messaging paused by support"), o.resolution && /* @__PURE__ */ R.createElement("p", { className: "order-resolution" }, o.resolution), !admin && ["reserved", "paid"].includes(o.status) && /* @__PURE__ */ R.createElement(OrderDispute, { key: "dispute-" + oid, id: oid, tr, busy, send }), /* @__PURE__ */ R.createElement("div", { className: "ad-actions" }, !admin && o.status === "reserved" && payer && Date.parse(o.expires_at) > Date.now() && action("paid", "Simulate payment"), !admin && o.status === "reserved" && (payer || Date.parse(o.expires_at) <= Date.now()) && action("cancel", "Cancel reservation"), !admin && o.status === "paid" && !payer && action("release", "Confirm receipt & release"), admin && ["reserved", "paid"].includes(o.status) && action("dispute", "Open dispute", true), admin && o.status === "disputed" && /* @__PURE__ */ R.createElement(R.Fragment, null, action("release", "Release", true), action("cancel", "Refund", true)), admin && o.status === "completed" && o.requested_at && !o.settled_at && action("settle", "Mark commission settled"), /* @__PURE__ */ R.createElement(AgentFeedback, { bn, o, busy, send, role: admin ? "admin" : customer ? "customer" : "agent" }))))), (!dashboard || !!o) && data?.messages && /* @__PURE__ */ R.createElement("div", { id: tab === "account" ? "application-chat" : void 0, className: "ad-stack ad-thread", key: oid }, /* @__PURE__ */ R.createElement("strong", null, oid ? tr("Order chat #", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u099A\u09CD\u09AF\u09BE\u099F #") + oid : tr("Application messages", "\u0986\u09AC\u09C7\u09A6\u09A8\u09C7\u09B0 \u09AC\u09BE\u09B0\u09CD\u09A4\u09BE")), /* @__PURE__ */ R.createElement(TranslationOptions, { value: autoLang, change: setLang }), /* @__PURE__ */ R.createElement(ChatLog, { logRef, key: oid, last: data.messages.at(-1)?.id }, !data.messages.length && /* @__PURE__ */ R.createElement("small", null, tr("No messages yet", "\u098F\u0996\u09A8\u0993 \u0995\u09CB\u09A8\u09CB \u09AC\u09BE\u09B0\u09CD\u09A4\u09BE \u09A8\u09C7\u0987")), data.messages.map((m) => /* @__PURE__ */ R.createElement("p", { key: m.id, "data-self": m.role === (admin ? "admin" : customer ? "customer" : "agent") }, /* @__PURE__ */ R.createElement("span", { className: "msg-meta" }, /* @__PURE__ */ R.createElement("b", null, Number(m.private) ? "Private note" : m.role === (admin ? "admin" : customer ? "customer" : "agent") ? tr("You", "\u0986\u09AA\u09A8\u09BF") : m.role)), m.body && /* @__PURE__ */ R.createElement(LocalText, { body: m.body, auto: m.role === (admin ? "admin" : customer ? "customer" : "agent") ? "" : autoLang }), !!Number(m.attached) && /* @__PURE__ */ R.createElement(ChatImage, { view: () => api(admin, "/desk", { agent_id: id, order_id: oid, action: "viewImage", message_id: m.id }) }), /* @__PURE__ */ R.createElement(ChatStamp, { m, mine: m.role === (admin ? "admin" : customer ? "customer" : "agent"), bn })))), data.typing && /* @__PURE__ */ R.createElement("small", { role: "status" }, "Typing\u2026"), (admin || !Number(o?.chat_locked)) && /* @__PURE__ */ R.createElement("form", { className: "chat-compose", onSubmit: postMessage }, /* @__PURE__ */ R.createElement("label", null, tr("Message \xB7 Never share OTP or PIN", "\u09AC\u09BE\u09B0\u09CD\u09A4\u09BE \xB7 OTP \u09AC\u09BE PIN \u09A6\u09C7\u09AC\u09C7\u09A8 \u09A8\u09BE"), /* @__PURE__ */ R.createElement("textarea", { onChange: () => {
    if (oid && !admin && Date.now() - typed.current > 9e3) {
      typed.current = Date.now();
      api(false, "/desk", { agent_id: id, order_id: oid, action: "typing" }).catch(() => {
      });
    }
  }, placeholder: tr("Write a message\u2026", "\u09AC\u09BE\u09B0\u09CD\u09A4\u09BE \u09B2\u09BF\u0996\u09C1\u09A8\u2026"), className: "aa-input", name: "body", required: true, maxLength: "1000" })), /* @__PURE__ */ R.createElement(OrderReplies, { bn, busy }), oid > 0 && /* @__PURE__ */ R.createElement(ChatAttachment, { bn }), admin && /* @__PURE__ */ R.createElement("label", null, /* @__PURE__ */ R.createElement("input", { type: "checkbox", name: "private", value: "1" }), "Private note"), /* @__PURE__ */ R.createElement(Btn, { type: "submit", className: "aa-btn aa-btn--primary", disabled: busy }, /* @__PURE__ */ R.createElement(SendLabel, { busy, bn }))))));
}
function ChatImage({ view }) {
  const [src, set] = R.useState(""), [err, fail] = R.useState(false);
  return /* @__PURE__ */ R.createElement("span", null, /* @__PURE__ */ R.createElement(Btn, { onClick: async () => {
    try {
      set(src ? "" : (await view()).image);
    } catch {
      fail(true);
    }
  } }, src ? "Hide" : "View image"), err && "Image unavailable", src && /* @__PURE__ */ R.createElement("img", { alt: "Order attachment", style: { display: "block", maxWidth: "100%", maxHeight: 360 }, src: "data:image/jpeg;base64," + src }));
}
function ChatLog({ last, children, logRef: box }) {
  const follow = R.useRef(true);
  R.useLayoutEffect(() => {
    if (follow.current) box.current.scrollTop = box.current.scrollHeight;
  }, [last]);
  return /* @__PURE__ */ R.createElement("div", { ref: box, "data-last": last, role: "log", tabIndex: 0, className: "ad-chat", onScroll: ({ currentTarget: t }) => {
    follow.current = t.scrollHeight - t.scrollTop - t.clientHeight < 48;
  } }, children);
}
function ChatAttachment({ bn }) {
  const field = R.useRef(null);
  const [preview, set] = R.useState(""), [error, fail] = R.useState("");
  const tr = (en, bd) => bn ? bd : en;
  function clear() {
    if (field.current) field.current.value = "";
    set("");
    fail("");
  }
  R.useEffect(() => {
    const form = field.current.form;
    form.addEventListener("reset", clear);
    return () => form.removeEventListener("reset", clear);
  }, []);
  R.useEffect(() => () => {
    if (preview) URL.revokeObjectURL(preview);
  }, [preview]);
  function pick(e) {
    const file = e.target.files[0];
    set("");
    fail("");
    if (!file) return;
    if (!["image/jpeg", "image/webp", "image/png"].includes(file.type) || !file.size || file.size > 1048576) {
      e.target.value = "";
      fail(tr("Choose a JPG, PNG or WebP up to 1 MB.", "\u09E7 \u098F\u09AE\u09AC\u09BF \u09AA\u09B0\u09CD\u09AF\u09A8\u09CD\u09A4 JPG, PNG \u09AC\u09BE WebP \u09AC\u09BE\u099B\u09C1\u09A8\u0964"));
      return;
    }
    set(URL.createObjectURL(file));
  }
  return /* @__PURE__ */ R.createElement("div", { className: "chat-file" }, /* @__PURE__ */ R.createElement("label", { className: "attach-control" }, tr("Attach image", "\u099B\u09AC\u09BF \u09AF\u09C1\u0995\u09CD\u09A4 \u0995\u09B0\u09C1\u09A8"), " \xB7 JPG, PNG, WebP \xB7 1 MB", /* @__PURE__ */ R.createElement("input", { ref: field, type: "file", name: "file", accept: "image/png,image/jpeg,image/webp", onChange: pick })), preview && /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("img", { src: preview, onLoad: (e) => {
    const img = e.currentTarget;
    if (Math.min(img.naturalWidth, img.naturalHeight) < 80 || Math.max(img.naturalWidth, img.naturalHeight) > 2048) {
      clear();
      fail(tr("Each side must be 80\u20132048 pixels.", "\u09AA\u09CD\u09B0\u09A4\u09BF \u09AA\u09BE\u09B6 \u09EE\u09E6\u2013\u09E8\u09E6\u09EA\u09EE \u09AA\u09BF\u0995\u09CD\u09B8\u09C7\u09B2 \u09B9\u09A4\u09C7 \u09B9\u09AC\u09C7\u0964"));
    }
  }, alt: tr("Attachment preview", "\u099B\u09AC\u09BF\u09B0 \u09AA\u09CD\u09B0\u09BF\u09AD\u09BF\u0989"), onError: () => {
    clear();
    fail(tr("Invalid image", "\u099B\u09AC\u09BF\u099F\u09BF \u09B8\u09A0\u09BF\u0995 \u09A8\u09DF"));
  } }), /* @__PURE__ */ R.createElement("small", { role: "status" }, Math.ceil((field.current?.files[0]?.size || 0) / 1024), " KB"), /* @__PURE__ */ R.createElement(Btn, { onClick: clear }, tr("Remove", "\u09B8\u09B0\u09BE\u09A8"))), error && /* @__PURE__ */ R.createElement("small", { role: "alert" }, error));
}
function OrderDispute({ id, tr, busy, send, manual = false }) {
  const min = manual ? 5 : 4, max = manual ? 300 : 200;
  const key2 = "case-" + id;
  const [reason, setReason] = R.useState("");
  const box = R.useRef(null);
  const count = reason.trim().length;
  return /* @__PURE__ */ R.createElement("details", { ref: box, className: "order-dispute" }, /* @__PURE__ */ R.createElement("summary", null, tr("Open dispute", "\u0985\u09AD\u09BF\u09AF\u09CB\u0997 \u0995\u09B0\u09C1\u09A8"), " \xB7 #", id), /* @__PURE__ */ R.createElement("form", { onSubmit: (event) => {
    event.preventDefault();
    if (!busy && count >= min && (manual || confirm(tr("Submit dispute for order", "\u098F\u0987 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0\u09C7 \u0985\u09AD\u09BF\u09AF\u09CB\u0997 \u099C\u09AE\u09BE \u09A6\u09C7\u09AC\u09C7\u09A8") + " #" + id + "?"))) send("dispute", { reason: reason.trim() });
  } }, /* @__PURE__ */ R.createElement("label", { htmlFor: key2 }, tr("What went wrong?", "\u0995\u09C0 \u09B8\u09AE\u09B8\u09CD\u09AF\u09BE \u09B9\u09DF\u09C7\u099B\u09C7?")), /* @__PURE__ */ R.createElement("small", { id: key2 + "-note" }, tr("Both parties can read this. Never include passwords, PINs or OTPs.", "\u0989\u09AD\u09DF \u09AA\u0995\u09CD\u09B7\u0987 \u09A6\u09C7\u0996\u09A4\u09C7 \u09AA\u09BE\u09B0\u09AC\u09C7\u09A8\u0964 \u09AA\u09BE\u09B8\u0993\u09DF\u09BE\u09B0\u09CD\u09A1, PIN \u09AC\u09BE OTP \u09B2\u09BF\u0996\u09AC\u09C7\u09A8 \u09A8\u09BE\u0964")), /* @__PURE__ */ R.createElement("small", null, tr("BAC stays locked during review. Add evidence in order chat.", "\u09AA\u09B0\u09CD\u09AF\u09BE\u09B2\u09CB\u099A\u09A8\u09BE\u09B0 \u09B8\u09AE\u09DF BAC \u09B2\u0995 \u09A5\u09BE\u0995\u09AC\u09C7\u0964 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u099A\u09CD\u09AF\u09BE\u099F\u09C7 \u09AA\u09CD\u09B0\u09AE\u09BE\u09A3 \u09A6\u09BF\u09A8\u0964")), /* @__PURE__ */ R.createElement("textarea", { id: key2, rows: "3", required: true, minLength: min, maxLength: max, "aria-describedby": key2 + "-note " + key2 + "-size", disabled: busy, value: reason, onChange: (e) => setReason(e.target.value) }), /* @__PURE__ */ R.createElement("small", { id: key2 + "-size" }, manual ? "Minimum 5 characters" : tr("Minimum 4 characters", "\u0985\u09A8\u09CD\u09A4\u09A4 \u09EA \u0985\u0995\u09CD\u09B7\u09B0"), " \xB7 ", reason.length, "/", max), /* @__PURE__ */ R.createElement("div", { className: "ad-actions" }, /* @__PURE__ */ R.createElement("button", { type: "button", disabled: busy, onClick: () => {
    setReason("");
    box.current.open = false;
    box.current.querySelector("summary").focus();
  } }, tr("Cancel", "\u09AC\u09BE\u09A4\u09BF\u09B2")), /* @__PURE__ */ R.createElement("button", { type: "submit", disabled: busy || count < min }, tr("Submit dispute", "\u099C\u09AE\u09BE \u09A6\u09BF\u09A8")))));
}
const orderPhrases = [
  ["Hello, are you available?", "\u09B9\u09CD\u09AF\u09BE\u09B2\u09CB, \u0986\u09AA\u09A8\u09BF \u0995\u09BF \u098F\u0996\u09A8 \u0986\u099B\u09C7\u09A8?"],
  ["Please confirm the payment method.", "\u09AA\u09C7\u09AE\u09C7\u09A8\u09CD\u099F\u09C7\u09B0 \u09AE\u09BE\u09A7\u09CD\u09AF\u09AE \u09A8\u09BF\u09B6\u09CD\u099A\u09BF\u09A4 \u0995\u09B0\u09C1\u09A8\u0964"],
  ["Please check your account.", "\u0986\u09AA\u09A8\u09BE\u09B0 \u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F \u099A\u09C7\u0995 \u0995\u09B0\u09C1\u09A8\u0964"],
  ["Please attach the receipt here.", "\u098F\u0996\u09BE\u09A8\u09C7 \u09B0\u09B8\u09BF\u09A6 \u09B8\u0982\u09AF\u09C1\u0995\u09CD\u09A4 \u0995\u09B0\u09C1\u09A8\u0964"],
  ["I need help with this order.", "\u098F\u0987 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0\u09C7 \u09B8\u09BE\u09B9\u09BE\u09AF\u09CD\u09AF \u09A6\u09B0\u0995\u09BE\u09B0\u0964"]
];
function OrderReplies({ bn = false, busy }) {
  return /* @__PURE__ */ R.createElement("details", { style: { gridColumn: "1/-1" } }, /* @__PURE__ */ R.createElement("summary", { style: { cursor: "pointer", paddingBlock: 12 } }, bn ? "\u09A6\u09CD\u09B0\u09C1\u09A4 \u0989\u09A4\u09CD\u09A4\u09B0" : "Quick replies \xB7 EN / \u09AC\u09BE\u0982\u09B2\u09BE"), orderPhrases.map((pair) => /* @__PURE__ */ R.createElement("div", { key: pair[0], className: "ad-actions" }, pair.map((text) => /* @__PURE__ */ R.createElement(Btn, { key: text, disabled: busy, onClick: (e) => {
    const field = e.currentTarget.form.elements.body;
    field.setRangeText(text, field.selectionStart, field.selectionEnd, "end");
    field.dispatchEvent(new Event("input", { bubbles: true }));
    field.focus();
  } }, text)))));
}
function TranslationOptions({ value, change }) {
  return /* @__PURE__ */ R.createElement("label", { className: "agent-line" }, /* @__PURE__ */ R.createElement("small", null, "Auto-translate \xB7 English / \u09AC\u09BE\u0982\u09B2\u09BE"), /* @__PURE__ */ R.createElement("select", { className: "aa-input", style: { width: "auto", minHeight: 44 }, value, onChange: (e) => change(e.target.value) }, /* @__PURE__ */ R.createElement("option", { value: "" }, "Off"), /* @__PURE__ */ R.createElement("option", { value: "en" }, "English"), /* @__PURE__ */ R.createElement("option", { value: "bn" }, "\u09AC\u09BE\u0982\u09B2\u09BE")), value && /* @__PURE__ */ R.createElement("small", null, "On device \xB7 Quick replies work without a language model. Other messages require browser translation support."));
}
const translators = /* @__PURE__ */ new Map();
async function localTranslation(body, from, to, automatic) {
  const opts = { sourceLanguage: from, targetLanguage: to };
  if (!window.Translator) return "";
  if (!translators.has(to)) {
    if (automatic && await window.Translator.availability(opts) !== "available") return "";
    if (!translators.has(to)) translators.set(to, window.Translator.create(opts).catch((e) => {
      translators.delete(to);
      throw e;
    }));
  }
  return (await translators.get(to)).translate(body);
}
function LocalText({ body, auto }) {
  const [result, set] = R.useState(""), [pending, lock] = R.useState(false);
  const pair = orderPhrases.find((p) => p.includes(body));
  const bangla = /[\u0980-\u09ff]/.test(body);
  R.useEffect(() => {
    let valid = true;
    set("");
    if (!auto || auto === (bangla ? "bn" : "en")) return;
    if (pair) set(pair.find((t) => t !== body));
    else if (bangla || /^[\x00-\x7f]+$/.test(body)) localTranslation(body, bangla ? "bn" : "en", auto, true).then((t) => {
      if (valid) set(t);
    }).catch(() => {
    });
    return () => {
      valid = false;
    };
  }, [auto, body]);
  async function translate() {
    if (result) return set("");
    if (pair) return set(pair.find((t) => t !== body));
    lock(true);
    try {
      set(await localTranslation(body, bangla ? "bn" : "en", bangla ? "en" : "bn", false));
    } catch {
      set("Translation unavailable on this device.");
    } finally {
      lock(false);
    }
  }
  return /* @__PURE__ */ R.createElement("span", null, body, (pair || window.Translator) && /* @__PURE__ */ R.createElement("button", { type: "button", style: { display: "block", background: "transparent", border: 0, color: "inherit", textDecoration: "underline", cursor: "pointer", padding: "8px 0" }, disabled: pending, onClick: translate }, pending ? "\u2026" : result ? "Hide translation" : bangla ? "English" : "\u09AC\u09BE\u0982\u09B2\u09BE"), result && /* @__PURE__ */ R.createElement("small", { lang: bangla ? "en" : "bn" }, result));
}
function ChatStamp({ m, mine, bn }) {
  const seen = !!(m.seen_at || m.seen);
  const stamp = String(m.created_at || "").replace("T", " ").slice(0, 16);
  return /* @__PURE__ */ R.createElement("span", { className: "chat-stamp" }, /* @__PURE__ */ R.createElement("time", null, stamp), mine && !Number(m.private) && /* @__PURE__ */ R.createElement("span", { "data-read": seen }, /* @__PURE__ */ R.createElement("svg", { "aria-hidden": "true", width: "18", height: "14", viewBox: "0 0 22 16", fill: "none", stroke: "currentColor", strokeWidth: "2", strokeLinecap: "round", strokeLinejoin: "round" }, /* @__PURE__ */ R.createElement("path", { d: "M1 8l4 4L15 2" }), (seen || m.delivered_at) && /* @__PURE__ */ R.createElement("path", { d: "M9 10l2 2L21 2" })), seen ? bn ? "\u09A6\u09C7\u0996\u09BE \u09B9\u09DF\u09C7\u099B\u09C7" : "Seen" : m.delivered_at ? bn ? "\u09AA\u09CC\u0981\u099B\u09C7\u099B\u09C7" : "Delivered" : bn ? "\u09AA\u09BE\u09A0\u09BE\u09A8\u09CB \u09B9\u09DF\u09C7\u099B\u09C7" : "Sent"));
}
function SendLabel({ busy, bn }) {
  return /* @__PURE__ */ R.createElement("span", { className: "chat-send-label" }, busy ? bn ? "\u09AA\u09BE\u09A0\u09BE\u09A8\u09CB \u09B9\u099A\u09CD\u099B\u09C7\u2026" : "Sending\u2026" : bn ? "\u09AA\u09BE\u09A0\u09BE\u09A8" : "Send", /* @__PURE__ */ R.createElement("svg", { "aria-hidden": "true", width: "17", height: "17", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "2", strokeLinejoin: "round" }, /* @__PURE__ */ R.createElement("path", { d: "M22 2 9 15M22 2l-7 20-6-7-7-6Z" })));
}
function TrialClock({ until }) {
  const [now, tick] = R.useState(Date.now);
  R.useEffect(() => {
    const timer = setInterval(() => tick(Date.now()), 1e3);
    return () => clearInterval(timer);
  }, []);
  const left = Math.max(0, Math.ceil((Date.parse(until) - now) / 1e3));
  return /* @__PURE__ */ R.createElement("small", { role: "timer" }, left ? "Time left \xB7 " + Math.floor(left / 60) + ":" + String(left % 60).padStart(2, "0") : "Deadline reached \xB7 Refresh status");
}
function printReport(title, lines, trial = true) {
  const win = window.open("", "_blank");
  if (!win) return;
  win.document.title = title;
  const h = win.document.createElement("h1");
  h.textContent = "BattleAsia \xB7 " + title;
  win.document.body.style.cssText = "font:16px/1.6 system-ui;color:#271949;margin:40px";
  h.style.color = "#6536b3";
  win.document.body.append(h);
  for (const row of [trial ? "Sandbox \xB7 No real payment or BAC transfer" : "BAC marketplace \xB7 Order record", ...lines]) {
    const p = win.document.createElement("p");
    p.textContent = row;
    win.document.body.append(p);
  }
  win.print();
}
function Revenue({ data, bn }) {
  const days = Array.from({ length: 7 }, (_, i) => {
    const day = new Date(Date.parse(data.today) + (i - 6) * 864e5).toISOString().slice(0, 10);
    return [day, Number(data.daily[day] || 0) / 1e4];
  });
  const tr = (en, bd) => bn ? bd : en;
  const fmt = (v) => v.toLocaleString(bn ? "bn-BD" : "en-US", { maximumFractionDigits: 4 });
  const totals = Object.entries(data.periods);
  const week = days.reduce((sum, [, v]) => sum + v, 0);
  const max = Math.max(1e-4, ...days.map(([, v]) => v));
  const labels = { Today: "\u0986\u099C", Week: "\u09B8\u09AA\u09CD\u09A4\u09BE\u09B9", Month: "\u09AE\u09BE\u09B8", Year: "\u09AC\u099B\u09B0" };
  const dateLabel = (day) => (/* @__PURE__ */ new Date(day + "T00:00:00Z")).toLocaleDateString(bn ? "bn-BD" : "en-GB", { day: "numeric", month: "short", year: "numeric", timeZone: "UTC" });
  const range = dateLabel(days[0][0]) + " \u2013 " + dateLabel(days[6][0]);
  function exportWeek() {
    const csv = ["Date,Commission (test BAC)", ...days.map(([day, v]) => day + "," + v.toFixed(4))].join("\r\n");
    const link = document.createElement("a");
    link.href = URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" }));
    link.download = "commission-7d-" + data.today + ".csv";
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 2e3);
  }
  return /* @__PURE__ */ R.createElement("div", { className: "ad-stack agent-report" }, /* @__PURE__ */ R.createElement("strong", { className: "income-heading" }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: "income" }), tr("Commission \xB7 BAC", "\u0995\u09AE\u09BF\u09B6\u09A8 \xB7 BAC")), /* @__PURE__ */ R.createElement("div", { className: "agent-metrics" }, totals.map(([k, v]) => /* @__PURE__ */ R.createElement("div", { key: k }, bn ? labels[k] || k : k, /* @__PURE__ */ R.createElement("strong", null, fmt(v / 1e4))))), /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, tr("Last 7 days", "\u0997\u09A4 \u09ED \u09A6\u09BF\u09A8")), /* @__PURE__ */ R.createElement("b", null, fmt(week), " BAC")), /* @__PURE__ */ R.createElement("small", null, range), week > 0 ? /* @__PURE__ */ R.createElement("div", { className: "agent-chart", "aria-label": range }, days.map(([day, v]) => /* @__PURE__ */ R.createElement("div", { key: day, title: day + " \xB7 " + fmt(v) + " BAC" }, /* @__PURE__ */ R.createElement("div", { style: { height: 3 + 70 * v / max, background: "var(--accent)", borderRadius: 6, opacity: v ? 1 : 0.18 } }), day.slice(8)))) : /* @__PURE__ */ R.createElement("small", { className: "income-note" }, tr("No commission earned in this period.", "\u098F\u0987 \u09B8\u09AE\u09DF\u09C7 \u0995\u09CB\u09A8\u09CB \u0995\u09AE\u09BF\u09B6\u09A8 \u09A8\u09C7\u0987\u0964")), /* @__PURE__ */ R.createElement("details", null, /* @__PURE__ */ R.createElement("summary", null, tr("Daily breakdown", "\u09A6\u09C8\u09A8\u09BF\u0995 \u09B9\u09BF\u09B8\u09BE\u09AC")), days.map(([day, v]) => /* @__PURE__ */ R.createElement("div", { className: "agent-line", key: day }, /* @__PURE__ */ R.createElement("time", null, day), /* @__PURE__ */ R.createElement("b", null, fmt(v), " BAC")))), /* @__PURE__ */ R.createElement("div", { className: "report-actions" }, /* @__PURE__ */ R.createElement(Btn, { onClick: exportWeek }, tr("7-day CSV", "\u09ED \u09A6\u09BF\u09A8\u09C7\u09B0 CSV")), /* @__PURE__ */ R.createElement(Btn, { onClick: () => printReport("Test commission report \xB7 " + data.today, [...totals.map(([k, v]) => k + " \xB7 " + v / 1e4 + " BAC"), ...days.map(([day, v]) => day + " \xB7 " + v + " BAC")]) }, tr("Print / PDF", "\u09AA\u09CD\u09B0\u09BF\u09A8\u09CD\u099F / PDF"))));
}
function Proof({ o, busy, send, view, payer }) {
  const [error, fail] = R.useState(""), [image, set] = R.useState("");
  const [draft, selectProof] = R.useState("");
  const serial = R.useRef(0);
  async function preview() {
    try {
      fail("");
      set((await view()).image);
    } catch (e) {
      fail(e.message);
    }
  }
  function upload(e) {
    const file = e.target.files[0];
    if (!file) return;
    const token = ++serial.current;
    e.target.value = "";
    selectProof("");
    if (!file.size || file.size > 1048576 || !["image/jpeg", "image/png", "image/webp"].includes(file.type)) return fail("Choose a JPG, PNG or WebP image up to 1 MB.");
    fail("");
    const reader = new FileReader();
    reader.onload = () => {
      const img = new Image();
      img.onload = () => {
        if (token !== serial.current) return;
        if (Math.min(img.width, img.height) < 80 || Math.max(img.width, img.height) > 2048) return fail("Each side must be 80\u20132048 pixels.");
        selectProof(reader.result);
      };
      img.onerror = () => {
        if (token === serial.current) fail("Cannot open this image.");
      };
      img.src = reader.result;
    };
    reader.onerror = () => fail("Cannot read image.");
    reader.readAsDataURL(file);
  }
  const canUpload = payer && ["reserved", "paid", "disputed"].includes(o.status);
  if (!o.hasProof && !canUpload) return null;
  return /* @__PURE__ */ R.createElement("div", { className: "proof-field" }, o.hasProof ? /* @__PURE__ */ R.createElement(Btn, { onClick: () => image ? set("") : preview() }, image ? "Hide proof" : "View proof") : /* @__PURE__ */ R.createElement("label", null, /* @__PURE__ */ R.createElement("strong", null, "Test payment proof"), /* @__PURE__ */ R.createElement("small", null, "Use a demo receipt only. Uploading does not mark this order paid."), /* @__PURE__ */ R.createElement("small", null, "JPG, PNG or WebP \xB7 80\u20132048 px \xB7 Up to 1 MB. Hide personal details."), /* @__PURE__ */ R.createElement("input", { type: "file", disabled: busy, accept: "image/png,image/webp,image/jpeg", onChange: upload })), !o.hasProof && draft && /* @__PURE__ */ R.createElement("div", { className: "ad-actions" }, /* @__PURE__ */ R.createElement("img", { src: draft, alt: "Proof preview", style: { maxWidth: "100%", maxHeight: 180, objectFit: "contain", width: "100%" } }), /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => selectProof("") }, "Remove"), /* @__PURE__ */ R.createElement(Btn, { className: "aa-btn aa-btn--primary", disabled: busy, onClick: () => {
    if (confirm("Share this test receipt with the other party and reviewers? It cannot be replaced.")) send("proof", { image: draft.split(",")[1] });
  } }, busy ? "Uploading\u2026" : "Upload proof")), image && /* @__PURE__ */ R.createElement("img", { style: { width: "100%", maxWidth: 540, display: "block" }, src: "data:image/jpeg;base64," + image, alt: "Order payment proof" }), error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error));
}
function RatingStar({ lit }) {
  return /* @__PURE__ */ R.createElement("svg", { width: "22", height: "22", viewBox: "0 0 24 24", "aria-hidden": "true", fill: lit ? "currentColor" : "none", stroke: "currentColor", strokeWidth: "1.8", strokeLinejoin: "round" }, /* @__PURE__ */ R.createElement("path", { d: "m12 2 3.1 6.4 7 1-5.1 5 1.2 7-6.2-3.3-6.2 3.3 1.2-7-5.1-5 7-1Z" }));
}
function RatingMarks({ score }) {
  return /* @__PURE__ */ R.createElement("span", { className: "review-marks", role: "img", "aria-label": score + "/5" }, [1, 2, 3, 4, 5].map((n) => /* @__PURE__ */ R.createElement(RatingStar, { key: n, lit: n <= score })));
}
function ReviewForm({ busy, send, bn }) {
  const [score, rate] = R.useState(0), [comment, write] = R.useState("");
  const tr = (en, bd) => bn ? bd : en;
  const labels = bn ? ["\u09A4\u09BE\u09B0\u0995\u09BE \u09AC\u09BE\u099B\u09C1\u09A8", "\u0996\u09C1\u09AC \u0996\u09BE\u09B0\u09BE\u09AA", "\u0996\u09BE\u09B0\u09BE\u09AA", "\u09AE\u09CB\u099F\u09BE\u09AE\u09C1\u099F\u09BF", "\u09AD\u09BE\u09B2\u09CB", "\u099A\u09AE\u09CE\u0995\u09BE\u09B0"] : ["Choose a rating", "Very poor", "Poor", "Fair", "Good", "Excellent"];
  return /* @__PURE__ */ R.createElement("form", { className: "trade-review", onSubmit: (e) => {
    e.preventDefault();
    if (score && !busy) send("rate", { rating: score, review_text: comment.trim() });
  } }, /* @__PURE__ */ R.createElement("fieldset", { disabled: busy }, /* @__PURE__ */ R.createElement("legend", null, tr("Rate this order", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0\u09C7\u09B0 \u09B0\u09C7\u099F\u09BF\u0982 \u09A6\u09BF\u09A8")), /* @__PURE__ */ R.createElement("div", { className: "trade-stars" }, [1, 2, 3, 4, 5].map((n) => /* @__PURE__ */ R.createElement("label", { key: n }, /* @__PURE__ */ R.createElement("input", { type: "radio", name: "rating", value: n, required: true, checked: score === n, onChange: () => rate(n), "aria-label": n + "/5 \xB7 " + labels[n] }), /* @__PURE__ */ R.createElement("span", { "aria-hidden": "true", "data-lit": n <= score }, /* @__PURE__ */ R.createElement(RatingStar, { lit: n <= score }))))), /* @__PURE__ */ R.createElement("small", { role: "status" }, score ? score + "/5 \xB7 " : "", labels[score])), /* @__PURE__ */ R.createElement("label", null, /* @__PURE__ */ R.createElement("span", { className: "review-caption" }, tr("Review (optional)", "\u09AE\u09A8\u09CD\u09A4\u09AC\u09CD\u09AF (\u0990\u099A\u09CD\u099B\u09BF\u0995)"), /* @__PURE__ */ R.createElement("small", null, comment.length, "/300")), /* @__PURE__ */ R.createElement("textarea", { className: "aa-input", rows: 3, value: comment, disabled: busy, onChange: (e) => write(e.target.value), maxLength: 300, placeholder: tr("How was your experience?", "\u0986\u09AA\u09A8\u09BE\u09B0 \u0985\u09AD\u09BF\u099C\u09CD\u099E\u09A4\u09BE \u0995\u09C7\u09AE\u09A8 \u099B\u09BF\u09B2?") })), /* @__PURE__ */ R.createElement("small", null, tr("Reviews may be public. Omit contact and payment details.", "\u09AE\u09A8\u09CD\u09A4\u09AC\u09CD\u09AF \u09AA\u09CD\u09B0\u0995\u09BE\u09B6 \u09B9\u09A4\u09C7 \u09AA\u09BE\u09B0\u09C7\u0964 \u09AF\u09CB\u0997\u09BE\u09AF\u09CB\u0997 \u09AC\u09BE \u09AA\u09C7\u09AE\u09C7\u09A8\u09CD\u099F\u09C7\u09B0 \u09A4\u09A5\u09CD\u09AF \u09A6\u09C7\u09AC\u09C7\u09A8 \u09A8\u09BE\u0964")), /* @__PURE__ */ R.createElement(Btn, { className: "aa-btn aa-btn--primary", type: "submit", disabled: !score || busy }, tr("Submit rating", "\u09B0\u09C7\u099F\u09BF\u0982 \u09A6\u09BF\u09A8")), /* @__PURE__ */ R.createElement("small", null, tr("You can rate this order only once.", "\u098F\u0995\u099F\u09BF \u0985\u09B0\u09CD\u09A1\u09BE\u09B0\u09C7 \u098F\u0995\u09AC\u09BE\u09B0\u0987 \u09B0\u09C7\u099F\u09BF\u0982 \u09A6\u09BF\u09A4\u09C7 \u09AA\u09BE\u09B0\u09AC\u09C7\u09A8\u0964")));
}
function AgentFeedback({ o, role, send, busy, bn = false }) {
  if (o.status !== "completed") return null;
  if (!+o.rating) return role === "customer" ? /* @__PURE__ */ R.createElement(ReviewForm, { key: o.id, busy, send, bn }) : null;
  return /* @__PURE__ */ R.createElement("div", { className: "rep-box trade-reviews" }, /* @__PURE__ */ R.createElement("div", { className: "review-caption" }, /* @__PURE__ */ R.createElement(RatingMarks, { score: o.rating }), /* @__PURE__ */ R.createElement("strong", null, bn ? "\u09AF\u09BE\u099A\u09BE\u0987\u0995\u09C3\u09A4 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0" : "Verified order")), (o.review_text || o.agent_reply) && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("small", null, +o.text_public ? bn ? "\u09AA\u09CD\u09B0\u0995\u09BE\u09B6\u09BF\u09A4" : "Published" : bn ? "\u09AA\u09CD\u09B0\u0995\u09BE\u09B6\u09BF\u09A4 \u09B9\u09DF\u09A8\u09BF" : "Not public"), /* @__PURE__ */ R.createElement("p", { dir: "auto" }, o.review_text), o.agent_reply && /* @__PURE__ */ R.createElement("blockquote", null, /* @__PURE__ */ R.createElement("b", null, bn ? "\u098F\u099C\u09C7\u09A8\u09CD\u099F" : "Agent"), /* @__PURE__ */ R.createElement("p", { dir: "auto" }, o.agent_reply)), role === "admin" && /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => send("publishReview", { text_public: !+o.text_public }) }, +o.text_public ? "Hide text" : "Publish text")), role === "agent" && !o.agent_reply && /* @__PURE__ */ R.createElement("form", { onSubmit: (e) => {
    e.preventDefault();
    send("replyReview", fields(e.currentTarget));
  } }, /* @__PURE__ */ R.createElement("label", null, "Public reply \xB7 subject to review", /* @__PURE__ */ R.createElement("textarea", { className: "aa-input", name: "agent_reply", required: true, maxLength: 300 })), /* @__PURE__ */ R.createElement(Btn, { type: "submit", disabled: busy }, "Reply")));
}
function AgentStars({ x, inline = false, bn = false }) {
  if (!+x.review_count) return /* @__PURE__ */ R.createElement("small", null, bn ? "\u098F\u0996\u09A8\u0993 \u09AF\u09BE\u099A\u09BE\u0987\u0995\u09C3\u09A4 \u09B0\u09C7\u099F\u09BF\u0982 \u09A8\u09C7\u0987" : "No verified ratings yet");
  const list = /* @__PURE__ */ R.createElement("div", { className: "trade-reviews" }, x.reviews.map((r, i) => /* @__PURE__ */ R.createElement("article", { key: i }, /* @__PURE__ */ R.createElement("div", { className: "review-caption" }, /* @__PURE__ */ R.createElement(RatingMarks, { score: r.rating }), /* @__PURE__ */ R.createElement("small", null, r.updated_at.slice(0, 10))), r.review_text && /* @__PURE__ */ R.createElement("p", { dir: "auto" }, r.review_text), r.agent_reply && /* @__PURE__ */ R.createElement("blockquote", null, /* @__PURE__ */ R.createElement("b", null, bn ? "\u098F\u099C\u09C7\u09A8\u09CD\u099F" : "Agent"), /* @__PURE__ */ R.createElement("p", { dir: "auto" }, r.agent_reply)))));
  return inline ? list : /* @__PURE__ */ R.createElement("details", { className: "rep-box" }, /* @__PURE__ */ R.createElement("summary", null, "\u2605 ", Number(x.rating).toFixed(2), " \xB7 ", x.review_count, " verified ratings"), list);
}
function AgentRanks({ cards, prefs }) {
  const leaders = cards.filter((x) => x.review_count && !+prefs[x.id]?.blocked).sort((a, b) => b.rating - a.rating || b.review_count - a.review_count || b.trades - a.trades || a.id - b.id).slice(0, 5);
  return /* @__PURE__ */ R.createElement("details", { className: "rep-box" }, /* @__PURE__ */ R.createElement("summary", null, "Top agents \xB7 Matching offers"), /* @__PURE__ */ R.createElement("small", null, "Ranked by average stars, then review count and completed orders. Only verified orders count."), !leaders.length && /* @__PURE__ */ R.createElement("p", null, "No verified ratings for these offers yet."), leaders.map((x, i) => /* @__PURE__ */ R.createElement("div", { key: x.id, className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, "#", i + 1, " \xB7 ", x.business), /* @__PURE__ */ R.createElement("span", null, "\u2605 ", x.rating, " \xB7 ", x.trades, " trades"))));
}
function OrderChanges({ rows }) {
  const prev = R.useRef(/* @__PURE__ */ new Map()), [notice, set] = R.useState("");
  R.useEffect(() => {
    const changes = [];
    for (const o of rows) {
      const old = prev.current.get(o.id);
      const state = [o.status, o.unread, o.rating, o.agent_reply, o.text_public, o.settled_at].join("|");
      if (old && old !== state || !old && +o.unread) changes.push("#" + o.id + " \xB7 " + o.status + (+o.unread ? " \xB7 " + o.unread + " unread" : ""));
      prev.current.set(o.id, state);
    }
    if (changes.length) set(changes.join(" / "));
  }, [rows]);
  return notice ? /* @__PURE__ */ R.createElement("div", { role: "status", className: "agent-line rep-box" }, "Order update \xB7 ", notice, /* @__PURE__ */ R.createElement(Btn, { onClick: () => set("") }, "Dismiss")) : null;
}
function ManualExport({ orders }) {
  function download() {
    const lines = orders.map((o) => [o.id, o.side, o.status, o.amount, o.price, o.currency, o.commission ?? "", o.settled_at ? "yes" : "no"].join(","));
    const url = URL.createObjectURL(new Blob([["Order,Customer side,Status,BAC,Price,Currency,Commission BAC,Settled", ...lines].join("\r\n")], { type: "text/csv" }));
    const a = document.createElement("a");
    a.href = url;
    a.download = "bac-orders.csv";
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1e3);
  }
  return /* @__PURE__ */ R.createElement(Btn, { onClick: download }, "CSV \xB7 Current page");
}
const agentLink = (tab) => "/user/shop?agent=" + tab;
function AgentPortal({ bn }) {
  const [d, set] = R.useState(), [error, fail] = R.useState("");
  const tr = (en, bd) => bn ? bd : en;
  const tab = new URLSearchParams(location.search).get("agent");
  const [attempt, retry] = R.useState(0);
  R.useEffect(() => {
    if (tab === "centre") return;
    let active = true;
    set(void 0);
    fail("");
    api(false, "").then((value) => {
      if (active) set(value);
    }).catch(() => {
      if (active) fail(bn ? "\u098F\u099C\u09C7\u09A8\u09CD\u099F\u09C7\u09B0 \u09A4\u09A5\u09CD\u09AF \u09B2\u09CB\u09A1 \u09B9\u09DF\u09A8\u09BF\u0964" : "Could not load agent information.");
    });
    return () => {
      active = false;
    };
  }, [tab, attempt, bn]);
  useAgentPresence(tab === "centre" ? null : d?.profile);
  const allowed = d?.sandbox && (d?.agent || d?.application?.status === "sandbox");
  const tabs = [["home", tr("Overview", "\u09B8\u09BE\u09B0\u09BE\u0982\u09B6")], ["orders", tr("Orders", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0")], ["chat", tr("Chat", "\u099A\u09CD\u09AF\u09BE\u099F")], ["income", tr("Earnings", "\u0986\u09DF")], ["market", tr("Market", "\u09AC\u09BE\u099C\u09BE\u09B0")]];
  if (tab === "centre") return /* @__PURE__ */ R.createElement("main", { className: "aa-page aa-page--wide agent-centre" }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("a", { href: "/user/shop" }, "\u2190 ", tr("Back to shop", "\u09B6\u09AA\u09C7 \u09AB\u09BF\u09B0\u09C1\u09A8"))), /* @__PURE__ */ R.createElement("h1", { className: "aa-h1" }, tr("Agent Centre", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09B8\u09C7\u09A8\u09CD\u099F\u09BE\u09B0")), /* @__PURE__ */ R.createElement(AgentPanel, { bn, expanded: true }));
  if (tab === "p2p") {
    const market = d?.markets.find((m) => m.country === (d.country || d.previewCountry));
    return /* @__PURE__ */ R.createElement("main", { className: "aa-page aa-page--wide p2p-page" }, /* @__PURE__ */ R.createElement("div", { className: "exchange-title" }, /* @__PURE__ */ R.createElement("h1", { className: "aa-h1" }, "P2P ", /* @__PURE__ */ R.createElement("em", null, tr("Marketplace", "\u09AE\u09BE\u09B0\u09CD\u0995\u09C7\u099F\u09AA\u09CD\u09B2\u09C7\u09B8"))), /* @__PURE__ */ R.createElement("a", { className: "aa-btn aa-btn--outline", href: agentLink("centre") }, /* @__PURE__ */ R.createElement(MarketIcon, { name: "person" }), tr("Agent Centre", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09B8\u09C7\u09A8\u09CD\u099F\u09BE\u09B0"), " \u2192")), !d && !error && /* @__PURE__ */ R.createElement("p", { role: "status" }, tr("Loading market\u2026", "\u09AC\u09BE\u099C\u09BE\u09B0 \u09B2\u09CB\u09A1 \u09B9\u099A\u09CD\u099B\u09C7\u2026")), error && /* @__PURE__ */ R.createElement("div", { role: "alert" }, error, " ", /* @__PURE__ */ R.createElement(Btn, { onClick: () => retry((n) => n + 1) }, tr("Retry", "\u0986\u09AC\u09BE\u09B0 \u099A\u09C7\u09B7\u09CD\u099F\u09BE \u0995\u09B0\u09C1\u09A8"))), d && /* @__PURE__ */ R.createElement(R.Fragment, null, !d.country && !d.previewCountry && /* @__PURE__ */ R.createElement("p", { className: "p2p-guidance" }, tr("Set your country in your player profile to see local agents and payment options.", "\u09B8\u09CD\u09A5\u09BE\u09A8\u09C0\u09DF \u098F\u099C\u09C7\u09A8\u09CD\u099F \u0993 \u09AA\u09C7\u09AE\u09C7\u09A8\u09CD\u099F \u09AA\u09A6\u09CD\u09A7\u09A4\u09BF \u09A6\u09C7\u0996\u09A4\u09C7 \u09AA\u09CD\u09B2\u09C7\u09DF\u09BE\u09B0 \u09AA\u09CD\u09B0\u09CB\u09AB\u09BE\u0987\u09B2\u09C7 \u09A6\u09C7\u09B6 \u09B8\u09C7\u099F \u0995\u09B0\u09C1\u09A8\u0964")), /* @__PURE__ */ R.createElement("section", { className: "p2p-context", "aria-label": "Market details" }, [
      [d.previewCountry ? "Demo market" : tr("Account market", "\u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F\u09C7\u09B0 \u09A6\u09C7\u09B6"), market?.name || d.country || tr("Country not set", "\u09A6\u09C7\u09B6 \u09B8\u09C7\u099F \u09B9\u09DF\u09A8\u09BF")],
      ...market ? [
        [tr("Currency", "\u09AE\u09C1\u09A6\u09CD\u09B0\u09BE"), market.currency],
        [tr("Languages", "\u09AD\u09BE\u09B7\u09BE"), market.languages?.split(",").join(", ") || "\u2014"]
      ] : [],
      [tr("Your time zone", "\u0986\u09AA\u09A8\u09BE\u09B0 \u09B8\u09AE\u09DF \u0985\u099E\u09CD\u099A\u09B2"), Intl.DateTimeFormat().resolvedOptions().timeZone]
    ].map(([name, value], i) => /* @__PURE__ */ R.createElement("div", { key: name, title: name }, /* @__PURE__ */ R.createElement(MarketIcon, { name: ["globe", "coin", "chat", "clock"][i] }), /* @__PURE__ */ R.createElement("small", null, name), /* @__PURE__ */ R.createElement("strong", null, value)))), d.sandbox ? /* @__PURE__ */ R.createElement(Marketplace, { seller: d.sellerAllowed, bn, market }) : d.manual ? /* @__PURE__ */ R.createElement(ManualMarket, { bn, seller: d.sellerAllowed, a: d.agent, expanded: true }) : /* @__PURE__ */ R.createElement("div", { className: "p2p-off" }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: "market" }), /* @__PURE__ */ R.createElement("div", null, /* @__PURE__ */ R.createElement("strong", null, tr("Trading unavailable", "\u09B2\u09C7\u09A8\u09A6\u09C7\u09A8 \u09AC\u09A8\u09CD\u09A7")), /* @__PURE__ */ R.createElement("p", null, tr("New orders are not available for your account right now.", "\u098F\u0987 \u09AE\u09C1\u09B9\u09C2\u09B0\u09CD\u09A4\u09C7 \u0986\u09AA\u09A8\u09BE\u09B0 \u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F\u09C7 \u09A8\u09A4\u09C1\u09A8 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09A8\u09C7\u0993\u09DF\u09BE \u09B9\u099A\u09CD\u099B\u09C7 \u09A8\u09BE\u0964"))))));
  }
  return /* @__PURE__ */ R.createElement("main", { className: "aa-page aa-page--wide" }, /* @__PURE__ */ R.createElement("div", { className: "agent-box ad-portal", "data-tab": tab }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("a", { href: agentLink("centre") }, "\u2190 ", tr("Agent Centre", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09B8\u09C7\u09A8\u09CD\u099F\u09BE\u09B0")), /* @__PURE__ */ R.createElement("span", { className: "ad-pill" }, "Sandbox \xB7 ", tr("Test BAC only", "\u09B6\u09C1\u09A7\u09C1 \u099F\u09C7\u09B8\u09CD\u099F BAC"))), /* @__PURE__ */ R.createElement("h1", { className: "aa-h1" }, tab === "market" ? tr("Agent marketplace", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09AE\u09BE\u09B0\u09CD\u0995\u09C7\u099F\u09AA\u09CD\u09B2\u09C7\u09B8") : tab === "income" ? tr("Agent earnings", "\u098F\u099C\u09C7\u09A8\u09CD\u099F\u09C7\u09B0 \u0986\u09DF") : tr("Agent dashboard", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09A1\u09CD\u09AF\u09BE\u09B6\u09AC\u09CB\u09B0\u09CD\u09A1")), error && /* @__PURE__ */ R.createElement("div", { role: "alert", className: "agent-retry" }, /* @__PURE__ */ R.createElement("span", null, error), /* @__PURE__ */ R.createElement(Btn, { onClick: () => retry((n) => n + 1) }, tr("Try again", "\u0986\u09AC\u09BE\u09B0 \u099A\u09C7\u09B7\u09CD\u099F\u09BE \u0995\u09B0\u09C1\u09A8"))), !d && !error && /* @__PURE__ */ R.createElement("p", { role: "status" }, tr("Loading\u2026", "\u09B2\u09CB\u09A1 \u09B9\u099A\u09CD\u099B\u09C7\u2026")), allowed && /* @__PURE__ */ R.createElement("nav", { className: "ad-tabs", "aria-label": tr("Agent", "\u098F\u099C\u09C7\u09A8\u09CD\u099F") }, tabs.map(([v, label]) => /* @__PURE__ */ R.createElement("a", { key: v, href: agentLink(v), "aria-current": tab === v ? "page" : void 0 }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: v }), label))), /* @__PURE__ */ R.createElement("div", { className: "agent-content" }, allowed && tab === "home" && d.profile && /* @__PURE__ */ R.createElement(AgentPerformance, { x: d.profile, bn, full: true }), d && (tab === "market" && d.sandbox ? /* @__PURE__ */ R.createElement(Marketplace, { seller: d.sellerAllowed, bn }) : allowed && tabs.some(([t]) => tab === t) ? /* @__PURE__ */ R.createElement(Desk, { id: d.application.id, bn, tab }) : /* @__PURE__ */ R.createElement("p", null, tr("Agent access unavailable. Check your application in Shop.", "\u09B6\u09AA\u09C7 \u0986\u09AC\u09C7\u09A6\u09A8\u09C7\u09B0 \u0985\u09AC\u09B8\u09CD\u09A5\u09BE \u09A6\u09C7\u0996\u09C1\u09A8\u0964"))))));
}
function MarketIcon({ name }) {
  if (name === "coin") return /* @__PURE__ */ R.createElement("img", { className: "trade-coin", alt: "", width: "19", height: "19", src: "/assets/bac-coin.webp?v=13" });
  const paths = {
    filter: "M3 7h4m4 0h10M3 17h10m4 0h4M7 5h4v4H7zM13 15h4v4h-4z",
    chevron: "M6 9l6 6 6-6",
    down: "M5 5l14 14M8 19h11V8",
    up: "M5 19L19 5M8 5h11v11",
    card: "M2 5h20v14H2zM2 10h20M6 15h3",
    notice: "M12 3L2 21h20ZM12 10v4M12 17v.2",
    orders: "M5 3h14v18H5zM9 8h6M9 12h6M9 16h3",
    person: "M16 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21v-2a8 6 0 0 1 16 0v2",
    globe: "M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0M2 12h20M12 2c-5 5-5 15 0 20 5-5 5-15 0-20",
    chat: "M21 11.5a9 9 0 0 1-13 8L3 21l1.5-5A9 9 0 1 1 21 11.5ZM8 10h8M8 14h5",
    coin: "M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0M8 8h6a2 2 0 0 1 0 4H9h5a2 2 0 0 1 0 4H8M10 6v12",
    clock: "M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0M12 6v6l4 2",
    star: "M12 2l3 6.3 7 1-5 5 1.2 7L12 18l-6.2 3.3L7 14.3l-5-5 7-1Z",
    search: "M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0M15 15l6 6"
  };
  return /* @__PURE__ */ R.createElement("svg", { "aria-hidden": "true", width: "18", height: "18", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "1.8", strokeLinecap: "round", strokeLinejoin: "round" }, /* @__PURE__ */ R.createElement("path", { d: paths[name] }));
}
function MarketCard({ x, onPick, bn, side, children, saved, toggle, chat, rank }) {
  const tr = (a, b) => bn ? b : a, online = !!+x.online, buy = side === "buy";
  const fmt = (n) => Number(n).toLocaleString(bn ? "bn-BD" : "en-US");
  const title = x.business || "AG-" + x.id;
  const initials = title.trim().split(/\s+/).slice(0, 2).map((word) => word[0]).join("").toUpperCase();
  return /* @__PURE__ */ R.createElement("article", { className: "ad-card offer-tile exchange-offer" }, /* @__PURE__ */ R.createElement("div", { className: "merchant-head" }, /* @__PURE__ */ R.createElement("span", { className: "merchant-icon" }, initials, x.avatar && !x.avatar.includes("/mock/") && /* @__PURE__ */ R.createElement("img", { src: x.avatar, alt: "", onError: (e) => e.currentTarget.hidden = true })), /* @__PURE__ */ R.createElement("div", null, /* @__PURE__ */ R.createElement("strong", null, title), /* @__PURE__ */ R.createElement("small", null, /* @__PURE__ */ R.createElement("span", { className: "offer-presence", "data-active": online }, online ? tr("Available", "\u0985\u09A8\u09B2\u09BE\u0987\u09A8") : tr("Away", "\u09AC\u09BF\u09B0\u09A4\u09BF\u09A4\u09C7")), " \xB7 ", x.language)), /* @__PURE__ */ R.createElement("button", { type: "button", className: "save-agent", "aria-label": tr("Favorite", "\u09AA\u099B\u09A8\u09CD\u09A6\u09C7\u09B0") + " " + title, "aria-pressed": saved, onClick: toggle }, /* @__PURE__ */ R.createElement(MarketIcon, { name: "star" }))), /* @__PURE__ */ R.createElement("div", { className: "merchant-methods" }, (x.methods || "Trial").split(/[,;]+/).filter(Boolean).map((m, i) => /* @__PURE__ */ R.createElement("span", { key: i }, m.trim()))), /* @__PURE__ */ R.createElement("div", { className: "merchant-limit" }, /* @__PURE__ */ R.createElement("div", null, /* @__PURE__ */ R.createElement("small", null, buy ? tr("Available BAC", "\u09AE\u099C\u09C1\u09A4 BAC") : tr("Order limit", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09B8\u09C0\u09AE\u09BE")), /* @__PURE__ */ R.createElement("strong", null, /* @__PURE__ */ R.createElement("img", { width: "20", height: "20", src: "/assets/bac-coin.webp?v=13", alt: "BAC" }), fmt(buy ? x.stock : x.order_cap))), /* @__PURE__ */ R.createElement("div", null, /* @__PURE__ */ R.createElement("small", null, tr("Daily limit", "\u09A6\u09C8\u09A8\u09BF\u0995 \u09B8\u09C0\u09AE\u09BE")), /* @__PURE__ */ R.createElement("strong", null, fmt(x.daily_limit), " BAC"))), /* @__PURE__ */ R.createElement(AgentPerformance, { x, bn }), /* @__PURE__ */ R.createElement("div", { className: "merchant-row" }, /* @__PURE__ */ R.createElement("details", { className: "merchant-info" }, /* @__PURE__ */ R.createElement("summary", null, /* @__PURE__ */ R.createElement(MarketIcon, { name: "chevron" }), tr("Agent profile", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09AA\u09CD\u09B0\u09CB\u09AB\u09BE\u0987\u09B2"), " ", /* @__PURE__ */ R.createElement("span", null, rank > 0 ? "#" + rank + " \xB7 " : "", +x.review_count ? "\u2605 " + x.rating + " (" + fmt(x.review_count) + ")" : !+x.closed_count ? tr("New agent", "\u09A8\u09A4\u09C1\u09A8 \u098F\u099C\u09C7\u09A8\u09CD\u099F") : tr("Unrated", "\u09B0\u09C7\u099F\u09BF\u0982 \u09A8\u09C7\u0987"))), /* @__PURE__ */ R.createElement("small", null, "AG-", x.id, " \xB7 ", x.country, " \xB7 ", x.opens === x.closes ? tr("All day", "\u09B8\u09BE\u09B0\u09BE\u09A6\u09BF\u09A8") : x.opens + " \u2013 " + x.closes, " \xB7 ", x.work_zone, " \xB7 ", workDays(x, bn)), x.public_bio && /* @__PURE__ */ R.createElement("p", null, x.public_bio), buy && /* @__PURE__ */ R.createElement("p", null, tr("Order limit", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09B8\u09C0\u09AE\u09BE"), " \xB7 ", fmt(x.order_cap), " BAC"), /* @__PURE__ */ R.createElement(AgentStars, { x, inline: true, bn })), children), /* @__PURE__ */ R.createElement("div", { className: "merchant-buttons" }, chat && /* @__PURE__ */ R.createElement(Btn, { onClick: chat, "aria-label": tr("Latest order chat", "\u09B6\u09C7\u09B7 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0\u09C7\u09B0 \u099A\u09CD\u09AF\u09BE\u099F") + " \xB7 " + title }, /* @__PURE__ */ R.createElement(MarketIcon, { name: "chat" }), tr("Chat", "\u099A\u09CD\u09AF\u09BE\u099F")), /* @__PURE__ */ R.createElement(Btn, { disabled: !online || (buy ? !+x.can_sell || !+x.stock : !+x.can_buy), className: "aa-btn aa-btn--primary", onClick: () => onPick(side) }, !online ? tr("Offline", "\u0985\u09AB\u09B2\u09BE\u0987\u09A8") : buy ? tr("Buy BAC", "BAC \u0995\u09BF\u09A8\u09C1\u09A8") : tr("Sell BAC", "BAC \u09AC\u09BF\u0995\u09CD\u09B0\u09BF \u0995\u09B0\u09C1\u09A8"))));
}
function Portfolio({ data, tab, bn }) {
  const tr = (a, b) => bn ? b : a;
  const wallet = tab === "income";
  const fmt = (n) => Number(n).toLocaleString(bn ? "bn-BD" : "en-US", { maximumFractionDigits: 4 });
  const inc = data.income;
  return /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("div", { className: "ad-hero" }, /* @__PURE__ */ R.createElement("div", null, /* @__PURE__ */ R.createElement("small", null, data.business, " \xB7 ", data.country), /* @__PURE__ */ R.createElement("h2", null, tr(wallet ? "Commission wallet" : "Available stock", wallet ? "\u0995\u09AE\u09BF\u09B6\u09A8 \u0993\u09DF\u09BE\u09B2\u09C7\u099F" : "\u09B8\u09CD\u099F\u0995\u09C7\u09B0 \u09AA\u09B0\u09BF\u09AE\u09BE\u09A3")), /* @__PURE__ */ R.createElement("strong", null, fmt(wallet ? data.commissionPaid / 1e4 : data.stock), " ", /* @__PURE__ */ R.createElement("small", null, "BAC")), /* @__PURE__ */ R.createElement("p", null, wallet ? tr("Approved test credits only", "\u09B6\u09C1\u09A7\u09C1 \u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09BF\u09A4 \u099F\u09C7\u09B8\u09CD\u099F \u0995\u09CD\u09B0\u09C7\u09A1\u09BF\u099F") : tr("Daily limit", "\u09A6\u09C8\u09A8\u09BF\u0995 \u09B8\u09C0\u09AE\u09BE") + " \xB7 " + fmt(data.dailyLimit) + " BAC")), /* @__PURE__ */ R.createElement("img", { src: "/assets/bac-coin.webp?v=13", width: "106", height: "106", alt: "" })), /* @__PURE__ */ R.createElement("div", { className: wallet ? "agent-metrics wallet-metrics" : "agent-metrics" }, (wallet ? [[tr("Earned", "\u09AE\u09CB\u099F \u0986\u09DF"), inc.units / 1e4], [tr("Requested", "\u0985\u09A8\u09C1\u09B0\u09CB\u09A7"), data.requested / 1e4], [tr("Available to request", "\u0985\u09A8\u09C1\u09B0\u09CB\u09A7\u09AF\u09CB\u0997\u09CD\u09AF"), (inc.unpaid - data.requested) / 1e4]] : [[tr("Reserved BAC", "\u09B8\u0982\u09B0\u0995\u09CD\u09B7\u09BF\u09A4 BAC"), data.reserved], [tr("Completed", "\u09B8\u09AE\u09CD\u09AA\u09A8\u09CD\u09A8"), inc.total], [tr("Volume \xB7 BAC", "\u09B2\u09C7\u09A8\u09A6\u09C7\u09A8 \xB7 BAC"), inc.volume], [tr("Disputes", "\u0985\u09AD\u09BF\u09AF\u09CB\u0997"), data.disputes]]).map(([k, v]) => /* @__PURE__ */ R.createElement("div", { key: k }, k, /* @__PURE__ */ R.createElement("strong", null, fmt(v || 0), wallet && /* @__PURE__ */ R.createElement("small", null, " BAC"))))), wallet && /* @__PURE__ */ R.createElement("small", { className: "income-note" }, tr("Open a completed order to request its commission. Admin approval credits your test wallet.", "\u0995\u09AE\u09BF\u09B6\u09A8\u09C7\u09B0 \u099C\u09A8\u09CD\u09AF \u09B8\u09AE\u09CD\u09AA\u09A8\u09CD\u09A8 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u0996\u09C1\u09B2\u09C1\u09A8\u0964 \u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09A8\u09C7\u09B0 \u09AA\u09B0 \u099F\u09C7\u09B8\u09CD\u099F \u0993\u09DF\u09BE\u09B2\u09C7\u099F\u09C7 \u099C\u09AE\u09BE \u09B9\u09AC\u09C7\u0964")));
}
function useAgentRelay(channel, refresh) {
  const latest = R.useRef(refresh);
  latest.current = refresh;
  const [connected, update] = R.useState(false);
  R.useEffect(() => {
    if (!channel || !["localhost", "127.0.0.1"].includes(location.hostname)) return;
    let ws, closed = false, retry, timer;
    function connect() {
      ws = new WebSocket("ws://127.0.0.1:8146");
      ws.onopen = () => ws.send(channel);
      ws.onmessage = (e) => {
        if (e.data === "ready") update(true);
        if (e.data === "refresh" && !document.hidden && !timer) timer = setTimeout(() => {
          timer = null;
          latest.current();
        }, 1200);
      };
      ws.onclose = () => {
        if (!closed) {
          update(false);
          retry = setTimeout(connect, 12e3);
        }
      };
    }
    connect();
    return () => {
      closed = true;
      clearTimeout(timer);
      clearTimeout(retry);
      ws.close();
      update(false);
    };
  }, [channel]);
  return connected;
}
function NavGlyph({ tab }) {
  const paths = { home: "M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z", orders: "M5 3h14v18l-3-2-4 2-4-2-3 2z M9 8h6 M9 12h4", chat: "M3 20l1-5a9 8 0 1 1 4 4z M9 11h6", income: "M3 3v18h18 M7 15l5-6 3 3 6-7", market: "M4 11v10h16V11 M2 10l3-7h14l3 7q-2 4-5 0-2 4-5 0-2 4-5 0-3 4-5 0 M10 21v-6h4v6" };
  return /* @__PURE__ */ R.createElement("svg", { "aria-hidden": "true", width: "18", height: "18", viewBox: "0 0 24 24", fill: "none", stroke: "currentColor", strokeWidth: "1.8", strokeLinecap: "round", strokeLinejoin: "round" }, /* @__PURE__ */ R.createElement("path", { d: paths[tab] }));
}
function useAgentPresence(p) {
  R.useEffect(() => {
    if (!p?.id || p.trial || !+p.available || +p.holiday || !+p.p2p_enabled) return;
    const pulse = () => {
      if (!document.hidden) api(false, "/desk", { action: "presence", agent_id: p.id }).catch(() => {
      });
    };
    pulse();
    const timer = setInterval(pulse, 6e4);
    document.addEventListener("visibilitychange", pulse);
    return () => {
      clearInterval(timer);
      document.removeEventListener("visibilitychange", pulse);
    };
  }, [p?.id, p?.trial, p?.available, p?.holiday, p?.p2p_enabled]);
}
function dayNames(bn) {
  return bn ? ["\u09B8\u09CB\u09AE", "\u09AE\u0999\u09CD\u0997\u09B2", "\u09AC\u09C1\u09A7", "\u09AC\u09C3\u09B9", "\u09B6\u09C1\u0995\u09CD\u09B0", "\u09B6\u09A8\u09BF", "\u09B0\u09AC\u09BF"] : ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
}
function workDays(x, bn) {
  return x.work_days === "1234567" ? bn ? "\u09AA\u09CD\u09B0\u09A4\u09BF\u09A6\u09BF\u09A8" : "Daily" : dayNames(bn).filter((_, i) => x.work_days?.includes(i + 1)).join(", ");
}
function AgentPerformance({ x, bn, full = false }) {
  const t = (en, bd) => bn ? bd : en;
  const sec = x.reply_seconds;
  const reply = sec == null ? "\u2014" : sec < 60 ? sec + t("s", " \u09B8\u09C7\u0995\u09C7\u09A8\u09CD\u09A1") : Math.round(sec / 60) + t(" min", " \u09AE\u09BF\u09A8\u09BF\u099F");
  if (!full && !x.trades && !x.closed_count) return null;
  const stats = [[t("Completed", "\u09B8\u09AE\u09CD\u09AA\u09A8\u09CD\u09A8"), x.trades], [t("Completion", "\u09B8\u09AE\u09CD\u09AA\u09A8\u09CD\u09A8\u09C7\u09B0 \u09B9\u09BE\u09B0"), x.completion_rate == null ? "\u2014" : x.completion_rate + "%"], [t("Avg. first reply", "\u0997\u09DC \u09AA\u09CD\u09B0\u09A5\u09AE \u0989\u09A4\u09CD\u09A4\u09B0"), reply]];
  return /* @__PURE__ */ R.createElement("div", { className: "p2p-performance" }, /* @__PURE__ */ R.createElement("strong", null, x.tier === "New" ? t("New agent", "\u09A8\u09A4\u09C1\u09A8 \u098F\u099C\u09C7\u09A8\u09CD\u099F") : x.tier, " ", full && x.review_count > 0 && " \xB7 \u2605 " + x.rating + " (" + x.review_count + ")"), /* @__PURE__ */ R.createElement("div", null, stats.map(([k, v]) => /* @__PURE__ */ R.createElement("span", { key: k }, /* @__PURE__ */ R.createElement("b", null, v), k))), full && /* @__PURE__ */ R.createElement("details", null, /* @__PURE__ */ R.createElement("summary", null, t("How ranking works", "\u09B0\u200D\u09CD\u09AF\u09BE\u0999\u09CD\u0995\u09C7\u09B0 \u09A8\u09BF\u09DF\u09AE")), /* @__PURE__ */ R.createElement("p", null, t("Completion counts completed and cancelled orders. Reply time averages answered chats on completed orders.", "\u09B8\u09AE\u09CD\u09AA\u09A8\u09CD\u09A8 \u0993 \u09AC\u09BE\u09A4\u09BF\u09B2 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09A5\u09C7\u0995\u09C7 \u09B9\u09BE\u09B0 \u0997\u09A3\u09A8\u09BE \u09B9\u09DF\u0964 \u09B8\u09AE\u09CD\u09AA\u09A8\u09CD\u09A8 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0\u09C7\u09B0 \u0989\u09A4\u09CD\u09A4\u09B0 \u09A6\u09C7\u0993\u09DF\u09BE \u099A\u09CD\u09AF\u09BE\u099F \u09A5\u09C7\u0995\u09C7 \u0997\u09DC \u09B8\u09AE\u09DF \u09B9\u09BF\u09B8\u09BE\u09AC \u09B9\u09DF\u0964")), /* @__PURE__ */ R.createElement("small", null, t("Orders \xB7 Reviews \xB7 Stars \xB7 Completion", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \xB7 \u09B0\u09BF\u09AD\u09BF\u0989 \xB7 \u09B8\u09CD\u099F\u09BE\u09B0 \xB7 \u09B8\u09AE\u09CD\u09AA\u09A8\u09CD\u09A8\u09C7\u09B0 \u09B9\u09BE\u09B0")), ["Bronze \xB7 1", "Silver \xB7 10 \xB7 3 \xB7 4\u2605 \xB7 90%", "Gold \xB7 50 \xB7 10 \xB7 4.5\u2605 \xB7 95%", "Elite \xB7 100 \xB7 20 \xB7 4.8\u2605 \xB7 98%"].map((row) => /* @__PURE__ */ R.createElement("div", { key: row }, row))));
}
function Destination({ sell, methods = [], bn = false, reset }) {
  const [rows, setRows] = R.useState(null), [failed, fail] = R.useState(false);
  const tr = (a, b) => bn ? b : a;
  R.useEffect(() => {
    if (!sell) return;
    let seq = 0;
    async function load() {
      const n = ++seq;
      try {
        const res = await request("/api/v2/wallet/payout-accounts");
        if (seq === n) {
          setRows((res.data ?? res).rows);
          fail(false);
        }
      } catch {
        if (seq === n) fail(true);
      }
    }
    const refresh = () => {
      reset?.();
      load();
    };
    load();
    window.addEventListener("payout-change", refresh);
    return () => {
      seq++;
      window.removeEventListener("payout-change", refresh);
    };
  }, [sell]);
  const choices = (rows || []).filter((x) => x.available && methods.includes(x.method));
  const [chosen, choose] = R.useState("");
  const current = choices.find((x) => String(x.id) === chosen) || choices.find((x) => x.primary) || choices[0];
  if (!sell) return /* @__PURE__ */ R.createElement("label", null, tr("Payment method", "\u09AA\u09C7\u09AE\u09C7\u09A8\u09CD\u099F \u09AE\u09BE\u09A7\u09CD\u09AF\u09AE"), /* @__PURE__ */ R.createElement("select", { className: "aa-input", name: "method", required: true, defaultValue: "" }, /* @__PURE__ */ R.createElement("option", { value: "", disabled: true }, tr("Choose a method", "\u09AE\u09BE\u09A7\u09CD\u09AF\u09AE \u09AC\u09BE\u099B\u09C1\u09A8")), methods.map((m) => /* @__PURE__ */ R.createElement("option", { key: m }, m))));
  return /* @__PURE__ */ R.createElement("label", null, tr("Receive payment on", "\u099F\u09BE\u0995\u09BE \u0997\u09CD\u09B0\u09B9\u09A3\u09C7\u09B0 \u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F"), /* @__PURE__ */ R.createElement("input", { type: "hidden", name: "method", value: current?.method || "" }), /* @__PURE__ */ R.createElement("select", { className: "aa-input", required: true, name: "account_id", value: current?.id || "", onChange: (e) => choose(e.target.value) }, !choices.length && /* @__PURE__ */ R.createElement("option", { value: "" }, failed ? tr("Unable to load", "\u09B2\u09CB\u09A1 \u09B9\u09DF\u09A8\u09BF") : rows ? tr("No matching account", "\u09AE\u09BF\u09B2\u099B\u09C7 \u098F\u09AE\u09A8 \u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F \u09A8\u09C7\u0987") : "\u2026"), choices.map((x) => /* @__PURE__ */ R.createElement("option", { key: x.id, value: x.id }, x.method, " \xB7 \u2022\u2022\u2022\u2022 ", x.last, " \xB7 ", x.holder))), !current && /* @__PURE__ */ R.createElement("small", null, methods.join(" / "), " \xB7 ", /* @__PURE__ */ R.createElement("a", { href: "/user/wallet" }, tr("Add account in Wallet", "\u0993\u09DF\u09BE\u09B2\u09C7\u099F\u09C7 \u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F \u09AF\u09CB\u0997 \u0995\u09B0\u09C1\u09A8"))));
}
function Identity({ id, admin = false, status, refresh, bn = false }) {
  const tr = (en, bd) => bn ? bd : en;
  const [doc, show] = R.useState(), [error, fail] = R.useState(""), [busy, lock] = R.useState(false);
  async function run(action, form) {
    lock(true);
    fail("");
    try {
      let inputs = {};
      if (form) {
        const file = form.image.files[0];
        if (!file?.size || file.size > 1048576 || !["image/jpeg", "image/png", "image/webp"].includes(file.type))
          throw Error(tr("Choose a JPG, PNG or WebP up to 1 MB.", "\u09E7 \u098F\u09AE\u09AC\u09BF \u09AA\u09B0\u09CD\u09AF\u09A8\u09CD\u09A4 JPG, PNG \u0985\u09A5\u09AC\u09BE WebP \u09AC\u09BE\u099B\u09C1\u09A8\u0964"));
        const image = new Image(), localUrl = URL.createObjectURL(file);
        try {
          image.src = localUrl;
          await image.decode().catch(() => {
            throw Error(tr("Image cannot be read.", "\u099B\u09AC\u09BF \u09AA\u09DC\u09BE \u09AF\u09BE\u099A\u09CD\u099B\u09C7 \u09A8\u09BE\u0964"));
          });
          if ([image.naturalWidth, image.naturalHeight].some((n) => n < 80 || n > 2048))
            throw Error(tr("Width and height must each be 80\u20132048 px.", "\u09AA\u09CD\u09B0\u09B8\u09CD\u09A5 \u0993 \u0989\u099A\u09CD\u099A\u09A4\u09BE \u0986\u09B2\u09BE\u09A6\u09BE\u09AD\u09BE\u09AC\u09C7 \u09EE\u09E6\u2013\u09E8\u09E6\u09EA\u09EE \u09AA\u09BF\u0995\u09CD\u09B8\u09C7\u09B2 \u09B9\u09A4\u09C7 \u09B9\u09AC\u09C7\u0964"));
        } finally {
          URL.revokeObjectURL(localUrl);
        }
        const url = await new Promise((ok, no) => {
          const reader = new FileReader();
          reader.onload = () => ok(reader.result);
          reader.onerror = no;
          reader.readAsDataURL(file);
        });
        inputs = { image: url.split(",")[1], kind: form.kind.value, consent: form.consent.checked };
      }
      const result = await api(admin, "/manual", { agent_id: id, action, revision: doc?.revision, ...inputs });
      if (action === "inspect") show(result);
      else {
        show(null);
        await refresh();
      }
    } catch (e) {
      fail(e.message || "Review failed");
    } finally {
      lock(false);
    }
  }
  return /* @__PURE__ */ R.createElement("section", { className: "ad-stack" }, /* @__PURE__ */ R.createElement("strong", null, tr("Identity document", "\u09AA\u09B0\u09BF\u099A\u09DF\u09AA\u09A4\u09CD\u09B0"), " \xB7 ", status || tr("Not submitted", "\u099C\u09AE\u09BE \u09B9\u09DF\u09A8\u09BF")), error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), admin && status === "pending" && (doc ? /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("span", null, doc.kind, " \xB7 DOB ", doc.dob), /* @__PURE__ */ R.createElement("img", { alt: "Private document", style: { maxWidth: "100%", maxHeight: 460 }, src: "data:image/jpeg;base64," + doc.image }), /* @__PURE__ */ R.createElement("div", { className: "ad-actions" }, /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => show(null) }, "Hide"), ["reject", "approve"].map((k) => /* @__PURE__ */ R.createElement(Btn, { key: k, disabled: busy, onClick: () => {
    if (confirm(k + " document after checking applicant, country and date of birth?")) run(k);
  } }, k)))) : /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => run("inspect") }, "Review document")), !admin && (!status || status === "rejected") && /* @__PURE__ */ R.createElement("form", { className: "identity-review", onSubmit: (e) => {
    e.preventDefault();
    run("upload", e.currentTarget);
  } }, /* @__PURE__ */ R.createElement("label", null, "Document", /* @__PURE__ */ R.createElement("select", { className: "aa-input", name: "kind" }, /* @__PURE__ */ R.createElement("option", { value: "national_id" }, "National ID"), /* @__PURE__ */ R.createElement("option", { value: "passport" }, "Passport"))), /* @__PURE__ */ R.createElement("label", null, "JPG, PNG, WebP \xB7 \u2264 1 MB \xB7 80\u20132048 px", /* @__PURE__ */ R.createElement("input", { required: true, type: "file", name: "image", accept: "image/jpeg,image/png,image/webp" })), /* @__PURE__ */ R.createElement("label", null, /* @__PURE__ */ R.createElement("input", { required: true, type: "checkbox", name: "consent" }), " I consent to manual identity review. The image is removed from the review record after a decision or after 7 days pending review."), /* @__PURE__ */ R.createElement(Btn, { type: "submit", disabled: busy }, tr("Submit privately", "\u09AF\u09BE\u099A\u09BE\u0987\u09DF\u09C7\u09B0 \u099C\u09A8\u09CD\u09AF \u099C\u09AE\u09BE \u09A6\u09BF\u09A8"))));
}
function ManualThread({ admin, id, order, role }) {
  const [autoLang, setLang] = R.useState("");
  const [data, set] = R.useState({ messages: [], files: [], typing: [] }), [error, fail] = R.useState(""), [busy, lock] = R.useState(false);
  const [proof, mark] = R.useState(false), [file, pick] = R.useState(null), [preview, view] = R.useState(null);
  const picker = R.useRef(), box = R.useRef(), form = R.useRef(), dialog = R.useRef(), pending = R.useRef(false), seen = R.useRef(0), typed = R.useRef(0);
  const args = { agent_id: id, order_id: order.id };
  const closed = [data.status, order.status].some((s) => ["completed", "cancelled"].includes(s));
  const [ready, valid] = R.useState(false);
  const [thumb, showThumb] = R.useState("");
  R.useEffect(() => {
    if (!file?.type.startsWith("image/")) return;
    const url = URL.createObjectURL(file);
    showThumb(url);
    return () => URL.revokeObjectURL(url);
  }, [file]);
  const canProve = !admin && !order.seller && (data.status || order.status) !== "requested";
  function visible() {
    const el = box.current;
    if (!el || !el.getClientRects().length || document.hidden || !document.hasFocus()) return false;
    const rect = el.getBoundingClientRect();
    return rect.bottom > 0 && rect.bottom <= innerHeight && el.scrollHeight - el.clientHeight - el.scrollTop < 32;
  }
  async function sync(send = false) {
    if (pending.current) {
      if (!send || busy) return;
      lock(true);
      while (pending.current) await new Promise((resolve) => setTimeout(resolve, 100));
      if (!form.current) {
        lock(false);
        return;
      }
    }
    if (!send && (!box.current?.getClientRects().length || document.hidden)) return;
    pending.current = true;
    try {
      if (visible()) seen.current = Number(box.current.dataset.last || 0);
      const payload = { ...args, action: send ? "message" : "thread", seen: seen.current, delivered: Number(box.current?.dataset.last || 0) };
      if (send) {
        lock(true);
        fail("");
        payload.body = form.current.elements.body.value.trim();
        if (!payload.body && !file) throw Error("Write a message or attach a file.");
        if (proof && !file) throw Error("Choose a payment screenshot or PDF.");
        if (file) {
          const encoded = await new Promise((ok, no) => {
            const reader = new FileReader();
            reader.onload = () => ok(reader.result.split(",")[1]);
            reader.onerror = () => no(Error("Unable to read file."));
            reader.readAsDataURL(file);
          });
          payload[file.type === "application/pdf" ? "pdf" : "image"] = encoded;
          payload.proof = proof;
        }
      } else payload.typing = Date.now() - typed.current < 6500;
      const result = await api(admin, "/manual", payload);
      if (!box.current) return;
      const follow = send || !box.current || box.current.scrollHeight - box.current.clientHeight - box.current.scrollTop < 32;
      set(result);
      if (send) {
        form.current?.reset();
        pick(null);
        mark(false);
        typed.current = 0;
      }
      if (follow) requestAnimationFrame(() => {
        if (box.current) box.current.scrollTop = box.current.scrollHeight;
      });
    } catch (e) {
      fail(e.message || "Could not update chat.");
    } finally {
      if (send) lock(false);
      pending.current = false;
    }
  }
  R.useEffect(() => {
    sync();
    const timer = setInterval(() => sync(), 2500);
    return () => clearInterval(timer);
  }, []);
  R.useEffect(() => {
    if (preview) {
      dialog.current?.showModal();
      return () => URL.revokeObjectURL(preview.url);
    }
  }, [preview]);
  async function fetchFile(m) {
    try {
      fail("");
      const result = await api(admin, "/manual", { ...args, action: "attachment", message_id: m.id });
      const image = result.type === "jpg";
      const url = URL.createObjectURL(new Blob([Uint8Array.from(atob(result.content), (c) => c.charCodeAt(0))], { type: image ? "image/jpeg" : "application/octet-stream" }));
      view({ url, image, name: "AG-" + order.id + "-" + m.id + (image ? ".jpg" : ".pdf") });
    } catch (e) {
      fail(e.message || "Unable to load attachment.");
    }
  }
  function fileButton(m) {
    return /* @__PURE__ */ R.createElement(Btn, { key: m.id, className: "mc-file", onClick: () => fetchFile(m) }, Number(m.is_proof) ? "Payment proof" : "Attachment", " \xB7 ", m.attachment_type === "pdf" ? "PDF" : "Photo", " #", m.id);
  }
  return /* @__PURE__ */ R.createElement("section", { className: "ad-thread ad-stack mc-panel", "aria-label": "Order chat" }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, "Order chat \xB7 AG-", order.id), /* @__PURE__ */ R.createElement("small", null, closed ? "Read only" : "Private order")), !!data.files.length && /* @__PURE__ */ R.createElement("details", { className: "mc-files", open: admin && order.status === "disputed" || void 0 }, /* @__PURE__ */ R.createElement("summary", null, "Files & evidence (", data.files.length, ")"), data.files.map(fileButton)), /* @__PURE__ */ R.createElement(TranslationOptions, { value: autoLang, change: setLang }), /* @__PURE__ */ R.createElement("div", { ref: box, className: "ad-chat mc-log", role: "log", "data-last": data.messages.at(-1)?.id }, !data.messages.length && /* @__PURE__ */ R.createElement("small", null, "Ask about this order. Do not share passwords, PINs, OTPs or ID documents."), data.messages.map((m) => /* @__PURE__ */ R.createElement("p", { key: m.id, "data-self": m.role === role }, /* @__PURE__ */ R.createElement("b", null, m.role === role ? "You" : m.role), m.body && /* @__PURE__ */ R.createElement(LocalText, { body: m.body, auto: m.role === role ? "" : autoLang }), m.attachment_type && fileButton(m), /* @__PURE__ */ R.createElement(ChatStamp, { m, mine: m.role === role })))), /* @__PURE__ */ R.createElement("small", { role: "status" }, !closed && data.typing.length ? data.typing.join(", ") + " typing\u2026" : ""), error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), !closed && /* @__PURE__ */ R.createElement("form", { ref: form, onSubmit: (e) => {
    e.preventDefault();
    sync(true);
  } }, /* @__PURE__ */ R.createElement("textarea", { className: "aa-input", name: "body", "aria-label": "Message", placeholder: "Write a message\u2026", maxLength: 800, disabled: busy, onChange: (e) => {
    typed.current = e.target.value.trim() ? Date.now() : 0;
  } }), /* @__PURE__ */ R.createElement(OrderReplies, { busy }), /* @__PURE__ */ R.createElement("div", { className: "mc-tools" }, /* @__PURE__ */ R.createElement("label", { className: "mc-picker" }, file ? "Replace file" : "Attach file", /* @__PURE__ */ R.createElement("input", { ref: picker, type: "file", disabled: busy, accept: "image/jpeg,image/png,image/webp,application/pdf", onChange: (e) => {
    const f = e.target.files[0];
    e.target.value = "";
    if (!f) return;
    if (f.size > 1048576 || !f.size || !["image/jpeg", "image/png", "image/webp", "application/pdf"].includes(f.type)) {
      pick(null);
      return fail("Choose a JPG, PNG, WebP or PDF up to 1 MB.");
    }
    valid(false);
    showThumb("");
    pick(f);
    fail("");
  } })), canProve && /* @__PURE__ */ R.createElement(Btn, { className: "mc-proof", "aria-pressed": proof, disabled: busy, onClick: () => {
    mark(!proof);
    if (!proof && !file) picker.current?.click();
  } }, proof ? "\u2713 Payment proof" : "Payment proof"), /* @__PURE__ */ R.createElement(Btn, { className: "mc-send", type: "submit", disabled: busy || file?.type.startsWith("image/") && !ready }, /* @__PURE__ */ R.createElement(SendLabel, { busy }))), file && /* @__PURE__ */ R.createElement("div", { className: "agent-line selected-file" }, thumb && file.type.startsWith("image/") && /* @__PURE__ */ R.createElement("img", { width: "80", height: "80", style: { objectFit: "contain" }, src: thumb, alt: "Attachment preview", onError: () => {
    pick(null);
    fail("Cannot open image.");
  }, onLoad: (e) => {
    const { naturalWidth: w, naturalHeight: h } = e.currentTarget;
    if (Math.min(w, h) < 80 || Math.max(w, h) > 2048) {
      pick(null);
      fail("Each side must be 80\u20132048 pixels.");
      return;
    }
    valid(true);
  } }), /* @__PURE__ */ R.createElement("small", { role: "status" }, file.name, " \xB7 ", Math.ceil(file.size / 1024), " KB"), /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => pick(null) }, "Remove")), /* @__PURE__ */ R.createElement("small", null, proof ? "Attach your receipt. Use \u201CPayment sent\u201D separately to record payment." : "JPG, PNG, WebP or PDF \xB7 1 MB max. Images 80\u20132048 px.")), preview && /* @__PURE__ */ R.createElement("dialog", { ref: dialog, className: "mc-dialog", "aria-label": "Attachment preview", onClose: () => view(null) }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, preview.name), /* @__PURE__ */ R.createElement(Btn, { onClick: () => dialog.current.close() }, "Close")), preview.image ? /* @__PURE__ */ R.createElement("img", { src: preview.url, alt: "Order attachment" }) : /* @__PURE__ */ R.createElement("p", null, "PDF attachment. Download only if you trust the sender."), /* @__PURE__ */ R.createElement("a", { href: preview.url, download: preview.name }, "Download ", preview.image ? "photo" : "PDF")));
}
function ManualOrders({ id, role, initialOrder = 0, queue = "", initialSide = "buy", initialAmount = "" }) {
  const [review, confirmQuote] = R.useState(""), [direction, setDirection] = R.useState(initialSide);
  const admin = role === "admin", agent = role === "agent";
  const [data, set] = R.useState(), [error, fail] = R.useState(""), [busy, lock] = R.useState(false), [amount, update] = R.useState(initialAmount), [chat, open] = R.useState(initialOrder);
  const pin = R.useRef(), seq = R.useRef(0), requestId = R.useRef();
  async function load(page = 1) {
    const n = ++seq.current;
    try {
      const d = await api(admin, "/manual?focus=" + initialOrder + "&agent_id=" + id + "&queue=" + encodeURIComponent(queue) + "&page=" + page);
      if (n === seq.current) {
        set(d);
        fail("");
      }
    } catch (e) {
      if (n === seq.current) fail(e.message);
    }
  }
  R.useEffect(() => {
    load();
  }, [id]);
  const panel = R.useRef();
  R.useEffect(() => {
    const page = data?.orders.current_page;
    if (!page) return;
    const timer = setInterval(() => {
      if (document.hidden || !panel.current?.getClientRects().length || busy) return;
      const n = seq.current;
      api(admin, "/manual?focus=" + initialOrder + "&agent_id=" + id + "&queue=" + encodeURIComponent(queue) + "&page=" + page).then((d) => {
        if (seq.current === n) set(d);
      }).catch(() => {
      });
    }, 7e3);
    return () => clearInterval(timer);
  }, [id, initialOrder, queue, data?.orders.current_page, busy]);
  async function act(action, o, extra = {}) {
    if (busy) return;
    if (!admin && !pin.current?.value) {
      pin.current?.focus();
      return fail("Enter your wallet PIN for this action.");
    }
    if (admin && ["cancel", "release"].includes(action)) {
      extra.reason = prompt("Resolution reason (5\u2013180 characters)");
      if (!extra.reason) return;
    }
    if (action === "paid") {
      extra.reference = prompt("Payment reference (6\u201364 letters, digits or hyphens)");
      if (!extra.reference) return;
    }
    const detail = o ? "AG-" + o.id + " \xB7 " + o.amount + " BAC \xB7 " + o.price + " " + o.currency : extra.side + " " + extra.amount + " BAC \xB7 " + extra.price + " " + data.currency;
    if (!confirm(detail + "\n" + (action === "release" ? "Confirm receipt in your own account before releasing BAC." : action === "reserve" ? "The seller\u2019s BAC locks on confirmation of a sale or agent acceptance of a purchase. Continue?" : action + "?"))) return;
    lock(true);
    fail("");
    try {
      if (action === "release" && !admin) extra.receipt_confirmed = true;
      await api(admin, "/manual", { action, agent_id: id, order_id: o?.id, walletPin: pin.current?.value, ...extra });
      if (action === "dispute") open(o.id);
      requestId.current = null;
      update("");
      await load(o ? data.orders.current_page : 1);
    } catch (e) {
      fail(e.message);
    } finally {
      if (pin.current) pin.current.value = "";
      lock(false);
    }
  }
  if (!data) return /* @__PURE__ */ R.createElement("p", { role: "status" }, error || "Loading orders\u2026");
  const price = data.rate > 0 ? (Number(amount) / data.rate).toFixed(2) : null;
  const quoteKey = [id, direction, amount, price, data.currency, data.rate, data.payoutMethods?.join(", ")].join("|");
  return /* @__PURE__ */ R.createElement("section", { ref: panel, className: "ad-stack ad-manual" }, /* @__PURE__ */ R.createElement(OrderAlerts, { rows: data.orders.data }), /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, data.business, " \xB7 Manual BAC orders"), /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => load(data.orders.current_page) }, "Refresh")), data.stats && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, "Commission overview \xB7 All completed orders"), /* @__PURE__ */ R.createElement(Btn, { onClick: () => printReport("Commission \xB7 " + data.business, Object.entries(data.stats).map(([key2, value]) => key2 + " \xB7 " + value + " BAC"), false) }, "Print / PDF")), /* @__PURE__ */ R.createElement("div", { className: "agent-metrics" }, Object.entries(data.stats).map(([k, v]) => /* @__PURE__ */ R.createElement("div", { key: k }, k, /* @__PURE__ */ R.createElement("strong", null, v, " BAC"))))), !admin && /* @__PURE__ */ R.createElement("label", null, "Wallet PIN \xB7 required for each transaction", /* @__PURE__ */ R.createElement("input", { ref: pin, className: "aa-input", type: "password", inputMode: "numeric", autoComplete: "off" })), !initialOrder && data.enabled && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("small", null, data.payoutMethods?.join(", ") ? data.payoutMethods?.join(", ") + " \xB7 " : "", price ? "1 " + data.currency + " = " + data.rate + " BAC" : "Rate unavailable"), /* @__PURE__ */ R.createElement("form", { onSubmit: (e) => {
    e.preventDefault();
    if (review !== quoteKey) {
      confirmQuote(quoteKey);
      return;
    }
    confirmQuote("");
    requestId.current ??= crypto.randomUUID();
    act("reserve", null, { ...fields(e.currentTarget), price, request_id: requestId.current });
  }, onChange: () => {
    requestId.current = null;
    confirmQuote("");
  } }, /* @__PURE__ */ R.createElement("label", null, "Direction", /* @__PURE__ */ R.createElement("select", { className: "aa-input", name: "side", value: direction, onChange: (e) => setDirection(e.target.value) }, data.canBuy && /* @__PURE__ */ R.createElement("option", { value: "buy" }, "Buy BAC"), data.canSell && /* @__PURE__ */ R.createElement("option", { value: "sell" }, "Sell BAC"))), /* @__PURE__ */ R.createElement(Destination, { key: direction, sell: direction === "sell", methods: data.payoutMethods, reset: () => confirmQuote("") }), /* @__PURE__ */ R.createElement("label", null, "Amount in BAC", /* @__PURE__ */ R.createElement("input", { name: "amount", value: amount, onChange: (e) => update(e.target.value), className: "aa-input", type: "number", min: "1", max: "400000", required: true })), review === quoteKey && /* @__PURE__ */ R.createElement("div", { className: "ad-notice" }, /* @__PURE__ */ R.createElement("strong", null, direction === "buy" ? "Buy" : "Sell", " ", amount, " BAC \xB7 ", price, " ", data.currency), /* @__PURE__ */ R.createElement("p", null, "Platform fee \xB7 0 BAC. Payment provider fees may apply."), /* @__PURE__ */ R.createElement("small", null, data.payoutMethods?.join(", "), " \xB7 Check the payment details in this order. ", direction === "buy" ? "Verify the recipient before paying." : "Check your account for cleared funds before releasing BAC.")), /* @__PURE__ */ R.createElement(Btn, { type: "submit", disabled: busy || !(price > 0) || !(direction === "buy" ? data.canBuy : data.canSell) }, review === quoteKey ? "Confirm" : "Review", " \xB7 ", price, " ", data.currency))), error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), !data.orders.total && /* @__PURE__ */ R.createElement("small", null, "No manual orders yet."), /* @__PURE__ */ R.createElement(OrderChanges, { rows: data.orders.data }), !!data.orders.data.length && /* @__PURE__ */ R.createElement(ManualExport, { orders: data.orders.data }), data.orders.data.map((o) => {
    const timed = ["requested", "reserved", "paid"].includes(o.status);
    const overdue = timed && Date.parse(o.expires_at) <= Date.now();
    const action = (k, l) => /* @__PURE__ */ R.createElement(Btn, { disabled: busy || overdue && k !== "dispute", onClick: () => act(k, o) }, l);
    return /* @__PURE__ */ R.createElement("article", { className: "ad-stack ad-notice", key: o.id }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, "AG-", o.id, " \xB7 ", admin ? "Customer " + o.side : o.seller ? "Sell" : "Buy", " \xB7 ", o.amount, " BAC"), /* @__PURE__ */ R.createElement("b", null, o.price, " ", o.currency)), /* @__PURE__ */ R.createElement("small", null, o.status, " ", timed && " \xB7 Deadline " + new Date(o.expires_at).toLocaleString(), " ", o.payment_ref && " \xB7 Ref " + o.payment_ref), o.payout_method && /* @__PURE__ */ R.createElement("div", { className: "payout-destination" }, /* @__PURE__ */ R.createElement("strong", null, o.payout_method), o.destination && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("span", null, o.destination.holder), /* @__PURE__ */ R.createElement("b", null, o.destination.account)), ["paid", "reserved", "disputed"].includes(o.status) && /* @__PURE__ */ R.createElement("small", null, "\u{1F512} ", o.amount, " BAC locked")), timed && /* @__PURE__ */ R.createElement(TrialClock, { until: o.expires_at }), o.status === "paid" && /* @__PURE__ */ R.createElement("strong", null, "Payment reported \xB7 BAC held until release or review"), o.status === "disputed" && /* @__PURE__ */ R.createElement("strong", null, "Under review \xB7 BAC held. Add evidence in the order chat."), o.dispute_reason && /* @__PURE__ */ R.createElement("div", { style: { overflowWrap: "anywhere" } }, "Case \xB7 ", o.dispute_reason), o.resolution_note && /* @__PURE__ */ R.createElement("div", { style: { overflowWrap: "anywhere" } }, o.status === "completed" ? "Released to buyer" : "Returned to seller", " \xB7 ", o.resolution_note), /* @__PURE__ */ R.createElement("div", { className: "mc-unread", role: "status" }, o.unread > 0 ? o.unread + " unread \xB7 " : "", o.proofs > 0 ? o.proofs + " payment proof(s)" : ""), o.commission != null && /* @__PURE__ */ R.createElement("small", null, "Commission \xB7 ", o.commission, " BAC ", o.settled_at && " \xB7 Paid"), o.status === "reserved" && /* @__PURE__ */ R.createElement("small", null, "Seller BAC held. Use only the account shown in this order. If missing, contact support. If payment was sent, never cancel. Open a dispute instead."), /* @__PURE__ */ R.createElement("div", { className: "ad-actions" }, agent && o.status === "requested" && (o.payout_method ? /* @__PURE__ */ R.createElement("form", { onSubmit: (e) => {
      e.preventDefault();
      act("accept", o, fields(e.currentTarget));
    } }, /* @__PURE__ */ R.createElement(Destination, { sell: true, methods: [o.payout_method] }), /* @__PURE__ */ R.createElement(Btn, { type: "submit", disabled: busy || overdue }, "Accept & lock BAC")) : action("accept", "Accept & hold BAC")), !admin && (o.status === "requested" || !o.seller && o.status === "reserved") && action("cancel", "Cancel unpaid"), !admin && !o.seller && o.status === "reserved" && action("paid", "Payment sent"), !admin && o.seller && o.status === "paid" && action("release", "Payment received \xB7 Release BAC"), admin && o.status === "disputed" && /* @__PURE__ */ R.createElement(R.Fragment, null, action("cancel", "Refund seller"), action("release", "Release to buyer")), admin && o.status === "completed" && !o.settled_at && o.commission > 0 && action("settle", "Pay commission"), /* @__PURE__ */ R.createElement(Btn, { "aria-expanded": chat === o.id, onClick: () => open(chat === o.id ? 0 : o.id) }, chat === o.id ? "Close chat" : o.status === "disputed" ? "Chat & evidence" : "Order chat")), ["completed", "cancelled"].includes(o.status) && /* @__PURE__ */ R.createElement(Btn, { onClick: () => printReport("Order #" + o.id, [data.business, o.status, "Customer side \xB7 " + o.side, o.amount + " BAC", o.price + " " + o.currency], false) }, "Receipt \xB7 Print / PDF"), !admin && ["paid", "reserved"].includes(o.status) && /* @__PURE__ */ R.createElement(OrderDispute, { manual: true, id: o.id, tr: (en) => en, busy, send: (action2, extra) => act(action2, o, extra) }), /* @__PURE__ */ R.createElement(AgentFeedback, { role, o, busy, send: (action2, extra) => act(action2, o, extra) }), chat === o.id && /* @__PURE__ */ R.createElement(ManualThread, { key: o.id, admin, id, order: o, role }));
  }), /* @__PURE__ */ R.createElement(Pager, { list: data.orders, change: load }));
}
function ManualMarket({ bn, seller, a, expanded = false }) {
  const [side, change] = R.useState("buy"), [qty, setQty] = R.useState(""), [fav, only] = R.useState(false), [note, notify] = R.useState("");
  const seed = R.useRef({});
  const path = "/manual?preferred=" + (bn ? "bn" : "en") + "&side=" + side + "&amount=" + encodeURIComponent(qty);
  function pick(x, amount = "", initialOrder = 0) {
    seed.current = { initialOrder, initialSide: side, initialAmount: amount };
    choose(x);
  }
  async function save(x, flag) {
    const reason = flag === "report" ? window.prompt("Describe the issue for admin without personal information")?.trim() : void 0;
    if (flag === "report" && !reason) return;
    try {
      await api(false, "/desk", { action: "preference", flag, reason, value: !+data.prefs[x.id]?.[flag], agent_id: x.id });
      if (flag === "blocked") choose(0);
      notify(flag === "report" ? "Report recorded" : "");
      set(await api(false, path));
    } catch (e) {
      fail(e.message);
    }
  }
  const [query, search] = R.useState(""), [language, lang] = R.useState(""), [method, pay] = R.useState("");
  const [data, set] = R.useState(), [id, choose] = R.useState(0), [error, fail] = R.useState("");
  R.useEffect(() => {
    let active = true;
    const t = setTimeout(() => api(false, path).then((d) => {
      if (active) set(d);
    }).catch((e) => {
      if (active) fail(e.message);
    }), 250);
    return () => {
      active = false;
      clearTimeout(t);
    };
  }, [path]);
  R.useEffect(() => {
    if (!data || !Object.values(data.prefs).some((p) => +p.watch && !+p.blocked)) return;
    const t = setInterval(() => {
      if (!document.hidden) api(false, path).then(set).catch(() => {
      });
    }, 3e4);
    return () => clearInterval(t);
  }, [data, path]);
  const offers = (data?.offers || []).filter((x) => (!language || language === x.language) && (!method || x.methods.split(", ").includes(method)) && +x[side === "buy" ? "can_sell" : "can_buy"] && x.order_cap >= Number(qty) && (!fav || +data.prefs[x.id]?.favorite) && [x.business, x.language, x.methods].join(" ").toLowerCase().includes(query.trim().toLowerCase()));
  return /* @__PURE__ */ R.createElement("details", { className: "agent-box", open: expanded || void 0 }, /* @__PURE__ */ R.createElement("summary", null, a ? "Agent dashboard \xB7 Manual BAC trading" : "Manual BAC trading"), /* @__PURE__ */ R.createElement("div", { className: "agent-content" }, error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), a && /* @__PURE__ */ R.createElement(Btn, { onClick: () => choose(a.id) }, "My agent desk"), data && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("div", { className: "c-tabs" }, (seller ? ["buy", "sell"] : ["buy"]).map((v) => /* @__PURE__ */ R.createElement(Btn, { key: v, "aria-pressed": side === v, onClick: () => {
    change(v);
    choose(0);
  } }, v === "buy" ? "Buy BAC" : "Sell BAC"))), /* @__PURE__ */ R.createElement("div", { role: "status" }, note, data.offers.filter((x) => x.online && +data.prefs[x.id]?.watch && !+data.prefs[x.id]?.blocked).map((x) => /* @__PURE__ */ R.createElement("span", { key: x.id }, " \xB7 ", x.business, " online"))), /* @__PURE__ */ R.createElement("label", null, "Amount \xB7 BAC", /* @__PURE__ */ R.createElement("input", { type: "number", min: "1", value: qty, onChange: (e) => setQty(e.target.value), className: "aa-input" })), /* @__PURE__ */ R.createElement("label", null, /* @__PURE__ */ R.createElement("input", { type: "checkbox", checked: fav, onChange: () => only(!fav) }), " Favorites"), /* @__PURE__ */ R.createElement("label", null, "Find an agent", /* @__PURE__ */ R.createElement("input", { className: "aa-input", type: "search", placeholder: "Name, language or payment method", value: query, onChange: (e) => search(e.target.value) })), /* @__PURE__ */ R.createElement(AgentRanks, { cards: offers, prefs: data.prefs }), /* @__PURE__ */ R.createElement("div", { className: "manual-filters" }, [["Language", language, lang, data.offers.map((x) => x.language)], ["Payment method", method, pay, data.offers.flatMap((x) => x.methods.split(", "))]].map(([label, val, set2, items]) => /* @__PURE__ */ R.createElement("label", { key: label }, label, /* @__PURE__ */ R.createElement("select", { className: "aa-input", value: val, onChange: (e) => {
    set2(e.target.value);
    choose(0);
  } }, /* @__PURE__ */ R.createElement("option", { value: "" }, "All"), [...new Set(items.filter(Boolean))].map((item) => /* @__PURE__ */ R.createElement("option", { key: item }, item)))))), !offers.length && /* @__PURE__ */ R.createElement("p", { role: "status" }, "No matching agents. Try another method or language."), /* @__PURE__ */ R.createElement("div", { className: "manual-offers" }, offers.map((x) => +data.prefs[x.id]?.blocked ? /* @__PURE__ */ R.createElement(Btn, { key: x.id, onClick: () => save(x, "blocked") }, "Unblock ", x.business) : /* @__PURE__ */ R.createElement("article", { key: x.id, className: "ad-card" }, /* @__PURE__ */ R.createElement(Btn, { disabled: !x.online, "aria-pressed": x.id === id, onClick: () => pick(x.id, qty) }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: "market" }), /* @__PURE__ */ R.createElement("span", null, x.avatar && /* @__PURE__ */ R.createElement("img", { alt: "", width: "40", height: "40", loading: "lazy", src: x.avatar, onError: (e) => e.currentTarget.hidden = true }), /* @__PURE__ */ R.createElement("strong", null, x.business, " \xB7 AG-", x.id), /* @__PURE__ */ R.createElement("small", null, x.online ? "Available" : "Away", " \xB7 ", x.opens === x.closes ? "All day" : x.opens + " \u2013 " + x.closes, " \xB7 ", x.work_zone, " \xB7 ", workDays(x, bn), " \xB7 Max ", x.order_cap, " BAC"), /* @__PURE__ */ R.createElement("small", null, x.public_bio), /* @__PURE__ */ R.createElement("small", null, [x.language, x.methods].filter(Boolean).join(" \xB7 "))), "\u2192"), /* @__PURE__ */ R.createElement(AgentPerformance, { x, bn }), /* @__PURE__ */ R.createElement(AgentStars, { x }), /* @__PURE__ */ R.createElement("div", { className: "c-tools" }, ["favorite", "watch", "blocked", "report"].map((flag, i) => /* @__PURE__ */ R.createElement(Btn, { key: flag, "aria-pressed": !!+data.prefs[x.id]?.[flag], onClick: () => save(x, flag) }, ["\u2605 Save", "Online alert", "Block", "Report"][i])), x.online && data.recent[x.id]?.side === side && /* @__PURE__ */ R.createElement(Btn, { onClick: () => pick(x.id, data.recent[x.id].amount) }, "Repeat \xB7 ", data.recent[x.id].amount, " BAC"))))), !offers.length && /* @__PURE__ */ R.createElement("p", { role: "status" }, "No matching agents. Try another search.")), /* @__PURE__ */ R.createElement(OrderInbox, { manual: true, onPick: (x) => pick(+x.agent_id, "", +x.id) }), id > 0 && /* @__PURE__ */ R.createElement(ManualOrders, { ...seed.current, key: [id, seed.current.initialOrder, seed.current.initialSide, seed.current.initialAmount].join("-"), id, role: a?.id === id ? "agent" : "customer" })));
}
function OrderInbox({ manual = false, bn = false, onPick }) {
  const tr = (en, bd) => bn ? bd : en;
  const [history, mode] = R.useState(false), [page, go] = R.useState(1), [tick, reload] = R.useReducer((n) => n + 1, 0);
  const [data, set] = R.useState(), [error, fail] = R.useState(false);
  const panel = R.useRef();
  R.useEffect(() => {
    let valid = true;
    api(false, "/desk?inbox=" + (manual ? "manual" : "trial") + "&history=" + Number(history) + "&page=" + page).then((d) => {
      if (valid) {
        set(d);
        fail(false);
      }
    }).catch(() => {
      if (valid) fail(true);
    });
    const refresh = () => {
      if (!document.hidden && panel.current?.getClientRects().length) reload();
    };
    const timer = setInterval(refresh, 7e3);
    document.addEventListener("visibilitychange", refresh);
    return () => {
      valid = false;
      clearInterval(timer);
      document.removeEventListener("visibilitychange", refresh);
    };
  }, [manual, history, page, tick]);
  const change = (p) => {
    set(null);
    go(p);
  };
  return /* @__PURE__ */ R.createElement("details", { className: "trade-orders", ref: panel, onToggle: (e) => {
    if (e.currentTarget.open) reload();
  } }, /* @__PURE__ */ R.createElement("summary", null, /* @__PURE__ */ R.createElement(MarketIcon, { name: "orders" }), tr("My orders", "\u0986\u09AE\u09BE\u09B0 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0"), " \xB7 ", error ? "\u2014" : data?.active ?? "\u2026", data?.orders.data.some((x) => +x.unread > 0) && /* @__PURE__ */ R.createElement("span", { role: "status" }, " \xB7 ", tr("New messages", "\u09A8\u09A4\u09C1\u09A8 \u09AC\u09BE\u09B0\u09CD\u09A4\u09BE"))), /* @__PURE__ */ R.createElement("div", { className: "order-inbox" }, /* @__PURE__ */ R.createElement("div", { className: "c-tabs" }, [false, true].map((h) => /* @__PURE__ */ R.createElement(Btn, { key: String(h), "aria-pressed": history === h, onClick: () => {
    if (history !== h) {
      change(1);
      mode(h);
    }
  } }, h ? tr("History", "\u0987\u09A4\u09BF\u09B9\u09BE\u09B8") : tr("Active", "\u099A\u09B2\u09AE\u09BE\u09A8")))), error ? /* @__PURE__ */ R.createElement(Btn, { onClick: reload }, tr("Retry", "\u0986\u09AC\u09BE\u09B0 \u099A\u09C7\u09B7\u09CD\u099F\u09BE \u0995\u09B0\u09C1\u09A8")) : !data ? "\u2026" : /* @__PURE__ */ R.createElement(R.Fragment, null, !data.orders.data.length && /* @__PURE__ */ R.createElement("small", null, history ? tr("No past orders", "\u09AA\u09C1\u09B0\u09CB\u09A8\u09CB \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09A8\u09C7\u0987") : tr("No active orders", "\u099A\u09B2\u09AE\u09BE\u09A8 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09A8\u09C7\u0987")), data.orders.data.map((x) => /* @__PURE__ */ R.createElement(Btn, { key: x.id, className: "inbox-row", onClick: () => {
    panel.current.open = false;
    onPick(x);
  } }, /* @__PURE__ */ R.createElement("span", null, "#", x.id, " \xB7 ", x.business || "AG-" + x.agent_id, /* @__PURE__ */ R.createElement("small", null, x.side === "buy" ? tr("Buy", "\u0995\u09CD\u09B0\u09DF") : tr("Sell", "\u09AC\u09BF\u0995\u09CD\u09B0\u09DF"), " \xB7 ", Number(x.amount).toLocaleString(), " BAC")), /* @__PURE__ */ R.createElement("span", null, x.status, +x.unread > 0 && /* @__PURE__ */ R.createElement("b", { className: "ad-pill" }, " \xB7 ", x.unread, " ", tr("unread", "\u0985\u09AA\u09A0\u09BF\u09A4")), /* @__PURE__ */ R.createElement("small", null, tr("Open chat", "\u099A\u09CD\u09AF\u09BE\u099F \u0996\u09C1\u09B2\u09C1\u09A8"), " \u2192")))), /* @__PURE__ */ R.createElement(Pager, { list: data.orders, change }))));
}
function Marketplace({ bn, market, seller }) {
  const [filters, showFilters] = R.useState(false), [active, setActive] = R.useState(0);
  const choices = R.useRef({ language: /* @__PURE__ */ new Set(), methods: /* @__PURE__ */ new Set() });
  const [side, setSide] = R.useState("buy"), [amount, amountSet] = R.useState(""), [note, notify] = R.useState("");
  const search = R.useRef(), favorites = R.useRef(), last = R.useRef(null);
  async function pref(x, flag) {
    const reason = flag === "report" ? window.prompt(tr("Report to admin \xB7 Describe the issue without private information", "\u09B8\u09AE\u09B8\u09CD\u09AF\u09BE \u09B2\u09BF\u0996\u09C1\u09A8, \u09AC\u09CD\u09AF\u0995\u09CD\u09A4\u09BF\u0997\u09A4 \u09A4\u09A5\u09CD\u09AF \u09A6\u09C7\u09AC\u09C7\u09A8 \u09A8\u09BE"))?.trim() : void 0;
    if (flag === "report" && !reason) return;
    try {
      await api(false, "/desk", { action: "preference", agent_id: x.id, flag, value: !Number(data.prefs[x.id]?.[flag]), reason });
      notify(flag === "report" ? tr("Report recorded", "\u09B0\u09BF\u09AA\u09CB\u09B0\u09CD\u099F \u099C\u09AE\u09BE \u09B9\u09DF\u09C7\u099B\u09C7") : "");
      load(data.agents.current_page, ref.current.value);
    } catch (e) {
      fail(e.message);
    }
  }
  const [data, set] = R.useState(null), [id, choose] = R.useState(0), [error, fail] = R.useState("");
  const tr = (en, bd) => bn ? bd : en;
  const [loading, pending] = R.useState(true);
  const request2 = R.useRef(0);
  async function load(page = 1, lang = "") {
    const seq = ++request2.current;
    const params = new URLSearchParams({ page, side, preferred: bn ? "bn" : "en", favorites: Number(favorites.current.checked), search: search.current.value, language: lang.trim(), amount: minimum.current.value, method: method.current.value.trim(), online: Number(online.current.checked) });
    amountSet(minimum.current.value);
    pending(true);
    fail("");
    try {
      const result = await api(false, "/desk?" + params);
      if (seq === request2.current) {
        for (const key2 of ["language", "methods"]) {
          const values = result.agents.data.map((a) => a[key2]);
          if (key2 === "language") values.push(market?.languages);
          values.forEach((v) => v?.split(/[,;]+/).map((m) => m.trim()).filter(Boolean).forEach((m) => choices.current[key2].add(m)));
        }
        setActive(["favorites", "search", "language", "amount", "method", "online"].filter((k) => !["", "0"].includes(params.get(k))).length);
        set(result);
      }
    } catch (e) {
      if (seq === request2.current) {
        fail(e.message);
        set(null);
      }
    } finally {
      if (seq === request2.current) pending(false);
    }
  }
  const minimum = R.useRef(), ref = R.useRef(), method = R.useRef(), online = R.useRef();
  R.useEffect(() => {
    load(1, ref.current.value);
  }, [side]);
  R.useEffect(() => {
    if (!data || id || !Object.values(data.prefs).some((p) => +p.watch && !+p.blocked)) return;
    const timer = setInterval(async () => {
      if (document.hidden) return;
      try {
        const res = await api(false, "/desk?online=1&watching=1");
        const names = res.agents.data.filter((x) => +res.prefs[x.id]?.watch && !+res.prefs[x.id]?.blocked).map((x) => x.business);
        if (names.length) notify(tr("Online now", "\u098F\u0996\u09A8 \u0985\u09A8\u09B2\u09BE\u0987\u09A8") + " \xB7 " + names.join(", "));
      } catch {
      }
    }, 3e4);
    return () => clearInterval(timer);
  }, [data, id]);
  return /* @__PURE__ */ R.createElement("div", { className: id ? "agent-box ad-portal p2p-order" : "agent-box ad-portal p2p-browse" }, id > 0 && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement(Btn, { onClick: () => choose(0) }, "\u2190 ", tr("All agents", "\u09B8\u09AC \u098F\u099C\u09C7\u09A8\u09CD\u099F")), /* @__PURE__ */ R.createElement(Desk, { customer: true, initialOrder: last.current?.order || 0, initialAmount: last.current?.amount || amount, quote: data, initialSide: last.current?.side || side, id, key: id, bn, refresh: () => load(data.agents.current_page, ref.current.value) })), /* @__PURE__ */ R.createElement("div", { className: "ad-stack", hidden: !!id, style: id ? { display: "none" } : {} }, seller && /* @__PURE__ */ R.createElement(PayoutAccounts, { bn }), /* @__PURE__ */ R.createElement("section", { className: "exchange-filters" }, /* @__PURE__ */ R.createElement("div", { className: "trade-bar" }, /* @__PURE__ */ R.createElement("div", { className: "c-tabs" }, /* @__PURE__ */ R.createElement(Btn, { "aria-pressed": side === "buy", onClick: () => setSide("buy") }, /* @__PURE__ */ R.createElement(MarketIcon, { name: "down" }), tr("Buy BAC", "BAC \u0995\u09BF\u09A8\u09C1\u09A8")), seller && /* @__PURE__ */ R.createElement(Btn, { "aria-pressed": side === "sell", onClick: () => setSide("sell") }, /* @__PURE__ */ R.createElement(MarketIcon, { name: "up" }), tr("Sell BAC", "BAC \u09AC\u09BF\u0995\u09CD\u09B0\u09BF \u0995\u09B0\u09C1\u09A8"))), /* @__PURE__ */ R.createElement("span", { className: "trade-rate" }, data?.rate > 0 ? "1 " + data.currency + " = " + Number(data.rate) + " BAC" : loading ? "\u2026" : tr("Rate unavailable", "\u09B0\u09C7\u099F \u09A8\u09C7\u0987")), data && /* @__PURE__ */ R.createElement(OrderInbox, { bn, onPick: (x) => {
    last.current = { order: +x.id };
    choose(+x.agent_id);
  } })), /* @__PURE__ */ R.createElement("small", { className: "exchange-warning" }, /* @__PURE__ */ R.createElement(MarketIcon, { name: "notice" }), tr("Sandbox \xB7 Test BAC only. Do not transfer money.", "\u09B6\u09C1\u09A7\u09C1 \u099F\u09C7\u09B8\u09CD\u099F BAC\u0964 \u099F\u09BE\u0995\u09BE \u09AA\u09BE\u09A0\u09BE\u09AC\u09C7\u09A8 \u09A8\u09BE\u0964")), note && /* @__PURE__ */ R.createElement("p", { role: "status" }, note), /* @__PURE__ */ R.createElement("button", { type: "button", className: "trade-filter-toggle", "aria-expanded": filters, "aria-controls": "market-query", onClick: () => showFilters(!filters) }, /* @__PURE__ */ R.createElement(MarketIcon, { name: "filter" }), tr("Filters", "\u09AB\u09BF\u09B2\u09CD\u099F\u09BE\u09B0"), active > 0 ? " \xB7 " + active : "", /* @__PURE__ */ R.createElement(MarketIcon, { name: "chevron" })), /* @__PURE__ */ R.createElement("form", { id: "market-query", "data-open": filters, className: "ad-filters market-search c-search", onSubmit: (e) => {
    e.preventDefault();
    load(1, ref.current.value);
  } }, /* @__PURE__ */ R.createElement("label", null, tr("Agent", "\u098F\u099C\u09C7\u09A8\u09CD\u099F"), /* @__PURE__ */ R.createElement("span", { className: "trade-field" }, /* @__PURE__ */ R.createElement(MarketIcon, { name: "search" }), /* @__PURE__ */ R.createElement("input", { ref: search, className: "aa-input", placeholder: "Search", maxLength: "60" }))), /* @__PURE__ */ R.createElement("label", null, tr("Language", "\u09AD\u09BE\u09B7\u09BE"), /* @__PURE__ */ R.createElement("span", { className: "trade-field" }, /* @__PURE__ */ R.createElement(MarketIcon, { name: "globe" }), /* @__PURE__ */ R.createElement("input", { list: "trade-language", ref, className: "aa-input", placeholder: tr("Any", "\u09B8\u09AC") }))), /* @__PURE__ */ R.createElement("label", null, tr("Payment method", "\u09AA\u09C7\u09AE\u09C7\u09A8\u09CD\u099F \u09AE\u09BE\u09A7\u09CD\u09AF\u09AE"), /* @__PURE__ */ R.createElement("span", { className: "trade-field" }, /* @__PURE__ */ R.createElement(MarketIcon, { name: "card" }), /* @__PURE__ */ R.createElement("input", { list: "trade-methods", ref: method, placeholder: tr("Any method", "\u09B8\u09AC \u09AE\u09BE\u09A7\u09CD\u09AF\u09AE"), className: "aa-input", maxLength: "50" }))), /* @__PURE__ */ R.createElement("label", null, tr("Amount \xB7 BAC", "\u09AA\u09B0\u09BF\u09AE\u09BE\u09A3 \xB7 BAC"), /* @__PURE__ */ R.createElement("span", { className: "trade-field" }, /* @__PURE__ */ R.createElement(MarketIcon, { name: "coin" }), /* @__PURE__ */ R.createElement("input", { type: "number", inputMode: "numeric", min: "1", max: "400000", className: "aa-input", ref: minimum, placeholder: "BAC" }))), /* @__PURE__ */ R.createElement("label", null, /* @__PURE__ */ R.createElement("input", { ref: favorites, type: "checkbox", role: "switch" }), tr("Favorites", "\u09AA\u099B\u09A8\u09CD\u09A6\u09C7\u09B0")), /* @__PURE__ */ R.createElement("label", null, /* @__PURE__ */ R.createElement("input", { ref: online, type: "checkbox", role: "switch" }), tr("Available only", "\u09B6\u09C1\u09A7\u09C1 \u099A\u09BE\u09B2\u09C1")), /* @__PURE__ */ R.createElement("div", { className: "market-actions" }, /* @__PURE__ */ R.createElement("button", { className: "aa-btn aa-btn--primary", type: "submit", disabled: loading }, tr("Find agents", "\u0996\u09C1\u0981\u099C\u09C1\u09A8")), /* @__PURE__ */ R.createElement(Btn, { onClick: (e) => {
    e.currentTarget.form.reset();
    load();
  } }, tr("Clear", "\u09AE\u09C1\u099B\u09C1\u09A8")))), ["language", "methods"].map((k) => /* @__PURE__ */ R.createElement("datalist", { key: k, id: "trade-" + k }, Array.from(choices.current[k]).sort().map((v) => /* @__PURE__ */ R.createElement("option", { value: v, key: v }))))), loading && /* @__PURE__ */ R.createElement("p", { role: "status" }, tr("Finding agents\u2026", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u0996\u09CB\u0981\u099C\u09BE \u09B9\u099A\u09CD\u099B\u09C7\u2026")), error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), !loading && data && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("div", { className: "market-summary", "aria-live": "polite" }, /* @__PURE__ */ R.createElement("strong", null, tr("Agents", "\u098F\u099C\u09C7\u09A8\u09CD\u099F"), " \xB7 ", data.agents.total), /* @__PURE__ */ R.createElement("span", { className: "market-stock" }, tr("Test balance", "\u099F\u09C7\u09B8\u09CD\u099F \u09AC\u09CD\u09AF\u09BE\u09B2\u09C7\u09A8\u09CD\u09B8"), " ", /* @__PURE__ */ R.createElement("img", { src: "/assets/bac-coin.webp?v=13", width: "20", height: "20", alt: "BAC" }), Number(data.balance).toLocaleString(bn ? "bn-BD" : "en-US", { maximumFractionDigits: 4 }))), !data.agents.total && /* @__PURE__ */ R.createElement("div", { className: "ad-notice market-empty", role: "status" }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: "market" }), /* @__PURE__ */ R.createElement("strong", null, tr("No matching agents in your region", "\u0986\u09AA\u09A8\u09BE\u09B0 \u0985\u099E\u09CD\u099A\u09B2\u09C7 \u0995\u09CB\u09A8\u09CB \u098F\u099C\u09C7\u09A8\u09CD\u099F \u09AE\u09C7\u09B2\u09C7\u09A8\u09BF")), /* @__PURE__ */ R.createElement("span", null, tr("Clear filters or check again later.", "\u09AB\u09BF\u09B2\u09CD\u099F\u09BE\u09B0 \u09AE\u09C1\u099B\u09C1\u09A8 \u0985\u09A5\u09AC\u09BE \u09AA\u09B0\u09C7 \u0986\u09AC\u09BE\u09B0 \u09A6\u09C7\u0996\u09C1\u09A8\u0964"))), data.leaders?.length > 0 && /* @__PURE__ */ R.createElement(AgentRanks, { cards: data.leaders, prefs: data.prefs }), /* @__PURE__ */ R.createElement("div", { className: "ad-cards" }, data.agents.data.map((x) => {
    const p = data.prefs[x.id] || {}, repeat = data.recent[x.id];
    if (+p.blocked) return /* @__PURE__ */ R.createElement("article", { className: "ad-card", key: x.id }, x.business, " ", /* @__PURE__ */ R.createElement(Btn, { onClick: () => pref(x, "blocked") }, tr("Unblock", "\u0986\u09A8\u09AC\u09CD\u09B2\u0995")));
    const latest = data.previous?.find((o) => +o.agent_id === +x.id)?.latest;
    return /* @__PURE__ */ R.createElement(MarketCard, { saved: !!+p.favorite, toggle: () => pref(x, "favorite"), rank: (data.leaders || []).findIndex((a) => +a.id === +x.id) + 1, chat: latest ? () => {
      last.current = { order: +latest };
      choose(x.id);
    } : null, key: x.id, x, bn, side, onPick: () => {
      last.current = null;
      choose(x.id);
    } }, /* @__PURE__ */ R.createElement("div", { className: "c-tools" }, /* @__PURE__ */ R.createElement("details", { className: "offer-more" }, /* @__PURE__ */ R.createElement("summary", { "aria-label": tr("More options", "\u0986\u09B0\u0993 \u0985\u09AA\u09B6\u09A8") }, "\u2022\u2022\u2022"), (!x.online || !!+p.watch) && /* @__PURE__ */ R.createElement(Btn, { "aria-pressed": !!+p.watch, onClick: () => pref(x, "watch") }, tr("Online alert", "\u0985\u09A8\u09B2\u09BE\u0987\u09A8 \u09A8\u09CB\u099F\u09BF\u09B6")), repeat && x.online && repeat.side === side && /* @__PURE__ */ R.createElement(Btn, { onClick: () => {
      last.current = repeat;
      choose(x.id);
    } }, tr("Repeat", "\u0986\u09AC\u09BE\u09B0"), " \xB7 ", repeat.amount), /* @__PURE__ */ R.createElement(Btn, { onClick: () => pref(x, "blocked") }, tr("Block", "\u09AC\u09CD\u09B2\u0995")), /* @__PURE__ */ R.createElement(Btn, { onClick: () => pref(x, "report") }, tr("Report", "\u09B0\u09BF\u09AA\u09CB\u09B0\u09CD\u099F")))), amount && data.rate > 0 && /* @__PURE__ */ R.createElement("strong", null, "\u2248 ", (+amount / data.rate).toFixed(2), " ", data.currency));
  })), /* @__PURE__ */ R.createElement(Pager, { list: data.agents, change: (p) => {
    choose(0);
    load(p, ref.current.value);
  } }))));
}
const phoneCodes = { "AD": "+376", "AE": "+971", "AF": "+93", "AG": "+1268", "AI": "+1264", "AL": "+355", "AM": "+374", "AO": "+244", "AQ": "+672", "AR": "+54", "AS": "+1684", "AT": "+43", "AU": "+61", "AW": "+297", "AX": "+358", "AZ": "+994", "BA": "+387", "BB": "+1246", "BD": "+880", "BE": "+32", "BF": "+226", "BG": "+359", "BH": "+973", "BI": "+257", "BJ": "+229", "BL": "+590", "BM": "+1441", "BN": "+673", "BO": "+591", "BR": "+55", "BS": "+1242", "BT": "+975", "BV": "+47", "BW": "+267", "BY": "+375", "BZ": "+501", "CA": "+1", "CC": "+61", "CD": "+243", "CF": "+236", "CG": "+242", "CH": "+41", "CI": "+225", "CK": "+682", "CL": "+56", "CM": "+237", "CN": "+86", "CO": "+57", "CR": "+506", "CU": "+53", "CV": "+238", "CW": "+599", "CX": "+61", "CY": "+357", "CZ": "+420", "DE": "+49", "DJ": "+253", "DK": "+45", "DM": "+1767", "DO": "+1809", "DZ": "+213", "EC": "+593", "EE": "+372", "EG": "+20", "EH": "+212", "ER": "+291", "ES": "+34", "ET": "+251", "FI": "+358", "FJ": "+679", "FK": "+500", "FM": "+691", "FO": "+298", "FR": "+33", "GA": "+241", "GB": "+44", "GD": "+1473", "GE": "+995", "GF": "+594", "GG": "+44", "GH": "+233", "GI": "+350", "GL": "+299", "GM": "+220", "GN": "+224", "GP": "+590", "GQ": "+240", "GR": "+30", "GS": "+500", "GT": "+502", "GU": "+1671", "GW": "+245", "GY": "+592", "HK": "+852", "HM": "+672", "HN": "+504", "HR": "+385", "HT": "+509", "HU": "+36", "ID": "+62", "IE": "+353", "IL": "+972", "IM": "+44", "IN": "+91", "IO": "+246", "IQ": "+964", "IR": "+98", "IS": "+354", "IT": "+39", "JE": "+44", "JM": "+1876", "JO": "+962", "JP": "+81", "KE": "+254", "KG": "+996", "KH": "+855", "KI": "+686", "KM": "+269", "KN": "+1869", "KP": "+850", "KR": "+82", "KW": "+965", "KY": "+1345", "KZ": "+7", "LA": "+856", "LB": "+961", "LC": "+1758", "LI": "+423", "LK": "+94", "LR": "+231", "LS": "+266", "LT": "+370", "LU": "+352", "LV": "+371", "LY": "+218", "MA": "+212", "MC": "+377", "MD": "+373", "ME": "+382", "MF": "+590", "MG": "+261", "MH": "+692", "MK": "+389", "ML": "+223", "MM": "+95", "MN": "+976", "MO": "+853", "MP": "+1670", "MQ": "+596", "MR": "+222", "MS": "+1664", "MT": "+356", "MU": "+230", "MV": "+960", "MW": "+265", "MX": "+52", "MY": "+60", "MZ": "+258", "NA": "+264", "NC": "+687", "NE": "+227", "NF": "+672", "NG": "+234", "NI": "+505", "NL": "+31", "NO": "+47", "NP": "+977", "NR": "+674", "NU": "+683", "NZ": "+64", "OM": "+968", "PA": "+507", "PE": "+51", "PF": "+689", "PG": "+675", "PH": "+63", "PK": "+92", "PL": "+48", "PM": "+508", "PN": "+870", "PR": "+1", "PS": "+970", "PT": "+351", "PW": "+680", "PY": "+595", "QA": "+974", "RE": "+262", "RO": "+40", "RS": "+381", "RU": "+7", "RW": "+250", "SA": "+966", "SB": "+677", "SC": "+248", "SD": "+249", "SE": "+46", "SG": "+65", "SH": "+290", "SI": "+386", "SJ": "+47", "SK": "+421", "SL": "+232", "SM": "+378", "SN": "+221", "SO": "+252", "SR": "+597", "SS": "+211", "ST": "+239", "SV": "+503", "SX": "+1721", "SY": "+963", "SZ": "+268", "TC": "+1649", "TD": "+235", "TF": "+262", "TG": "+228", "TH": "+66", "TJ": "+992", "TK": "+690", "TL": "+670", "TM": "+993", "TN": "+216", "TO": "+676", "TR": "+90", "TT": "+1868", "TV": "+688", "TW": "+886", "TZ": "+255", "UA": "+380", "UG": "+256", "US": "+1", "UY": "+598", "UZ": "+998", "VA": "+379", "VC": "+1784", "VE": "+58", "VG": "+1284", "VI": "+1340", "VN": "+84", "VU": "+678", "WF": "+681", "WS": "+685", "XK": "+383", "YE": "+967", "YT": "+262", "ZA": "+27", "ZM": "+260", "ZW": "+263" };
function AgentPhone({ market, tr, bn }) {
  const [choice, choose] = R.useState("");
  const region = choice || (phoneCodes[market] ? market : "");
  const names = R.useMemo(() => new Intl.DisplayNames([bn ? "bn" : "en"], { type: "region" }), [bn]);
  return /* @__PURE__ */ R.createElement("div", { className: "agent-phone" }, /* @__PURE__ */ R.createElement("label", null, tr("Calling code", "\u09A6\u09C7\u09B6\u09C7\u09B0 \u0995\u09CB\u09A1"), /* @__PURE__ */ R.createElement("select", { className: "aa-input", name: "phoneRegion", value: region, onChange: (e) => choose(e.target.value) }, /* @__PURE__ */ R.createElement("option", { value: "" }, tr("Code", "\u0995\u09CB\u09A1")), Object.entries(phoneCodes).map(([iso, code]) => /* @__PURE__ */ R.createElement("option", { key: iso, value: iso }, iso, " ", code, " \xB7 ", names.of(iso))))), /* @__PURE__ */ R.createElement("label", null, "WhatsApp", /* @__PURE__ */ R.createElement("input", { className: "aa-input", name: "whatsapp", type: "tel", dir: "ltr", autoComplete: "tel", maxLength: 32, placeholder: region ? tr("Phone number", "\u09AB\u09CB\u09A8 \u09A8\u09AE\u09CD\u09AC\u09B0") : tr("+Country code and number", "+\u0995\u09CB\u09A1 \u0993 \u09A8\u09AE\u09CD\u09AC\u09B0"), onInput: (e) => e.target.setCustomValidity("") })));
}
const marketHints = {
  BD: ["+880", "bKash", "Nagad", "Bank transfer"],
  IN: ["+91", "UPI", "Bank transfer"],
  PK: ["+92", "JazzCash", "Easypaisa", "Bank transfer"],
  ID: ["+62", "DANA", "GoPay", "Bank transfer"],
  PH: ["+63", "GCash", "Maya", "Bank transfer"]
};
function MarketPicker({ markets, value, onPick, tr }) {
  const [filter, search] = R.useState("");
  const matches = markets.filter((m) => [m.country, m.name, m.currency].join(" ").toLowerCase().includes(filter.trim().toLowerCase()));
  return /* @__PURE__ */ R.createElement("div", { className: "apply-market" }, markets.length > 3 && /* @__PURE__ */ R.createElement("label", null, tr("Find market", "\u09A6\u09C7\u09B6 \u0996\u09C1\u0981\u099C\u09C1\u09A8"), /* @__PURE__ */ R.createElement("input", { type: "search", className: "aa-input", placeholder: tr("Country or currency", "\u09A6\u09C7\u09B6 \u09AC\u09BE \u09AE\u09C1\u09A6\u09CD\u09B0\u09BE"), value: filter, onChange: (e) => search(e.target.value) })), /* @__PURE__ */ R.createElement("label", null, tr("Country", "\u09A6\u09C7\u09B6"), /* @__PURE__ */ R.createElement("select", { className: "aa-input", name: "country", required: true, value, onChange: (e) => {
    onPick(e.target.value);
    search("");
  } }, /* @__PURE__ */ R.createElement("option", { value: "" }, tr("Select market", "\u09A6\u09C7\u09B6 \u09AC\u09BE\u099B\u09C1\u09A8")), markets.filter((m) => matches.includes(m) || m.country === value).map((m) => /* @__PURE__ */ R.createElement("option", { key: m.country, value: m.country }, Array.from(m.country.toUpperCase(), (c) => String.fromCodePoint(127397 + c.charCodeAt(0))).join(""), " ", m.name, " \xB7 ", m.currency)))), !matches.length && filter && /* @__PURE__ */ R.createElement("small", { role: "status" }, tr("No matching market", "\u09A6\u09C7\u09B6 \u09AA\u09BE\u0993\u09DF\u09BE \u09AF\u09BE\u09DF\u09A8\u09BF")));
}
function AgentPanel({ bn, expanded = false }) {
  const [country, pick] = R.useState("");
  const [d, set] = R.useState(null), [busy, lock] = R.useState(false), [error, fail] = R.useState(""), [open, toggle] = R.useState(expanded);
  const tr = (en, bd) => bn ? bd : en;
  async function load(body) {
    lock(true);
    fail("");
    try {
      if (body) await api(false, "/apply", body);
      set(await api(false, ""));
    } catch (e) {
      fail(e.message || "Please retry");
    } finally {
      lock(false);
    }
  }
  R.useEffect(() => {
    load();
  }, []);
  useAgentPresence(expanded ? d?.profile : null);
  const a = d?.application;
  const market = country || d?.country || "";
  const methods = (marketHints[market] || []).slice(1);
  const stage = { pending: 1, review: 1, contacted: 1, verification: 2, approved: 3 }[a?.status] ?? 0;
  const choices = d?.applicationCountries ? Object.entries(d.applicationCountries).map(([country2, [name]]) => d.markets.find((m) => m.country === country2) || { country: country2, name, currency: tr("Application only", "\u09B6\u09C1\u09A7\u09C1 \u0986\u09AC\u09C7\u09A6\u09A8") }) : d?.markets || [];
  const closed = !!d && (!choices.length || !!d.country && !choices.some((m) => m.country === d.country));
  const input = (name, en, bd, props = {}) => /* @__PURE__ */ R.createElement("label", null, tr(en, bd), /* @__PURE__ */ R.createElement("input", { className: "aa-input", required: true, name, ...props }));
  return /* @__PURE__ */ R.createElement(R.Fragment, null, expanded && d?.profile && /* @__PURE__ */ R.createElement(AgentHours, { p: d.profile, bn, reload: () => load() }), d?.manual && /* @__PURE__ */ R.createElement(ManualMarket, { bn, seller: d.sellerAllowed, a: d.agent }), d && !d.manual && !d.sandbox && expanded && /* @__PURE__ */ R.createElement("div", { className: "trade-off" }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: "market" }), /* @__PURE__ */ R.createElement("div", null, /* @__PURE__ */ R.createElement("strong", null, tr("Trade with agents", "\u098F\u099C\u09C7\u09A8\u09CD\u099F\u09C7\u09B0 \u09B8\u0999\u09CD\u0997\u09C7 \u0995\u09C7\u09A8\u09BE\u09AC\u09C7\u099A\u09BE")), /* @__PURE__ */ R.createElement("small", null, tr("BAC trading is unavailable right now.", "\u098F\u0996\u09A8 BAC \u0995\u09C7\u09A8\u09BE\u09AC\u09C7\u099A\u09BE \u09AC\u09A8\u09CD\u09A7\u0964")))), d?.sandbox && /* @__PURE__ */ R.createElement("div", { className: "agent-box ad-launch" }, (d.agent || a?.status === "sandbox") && /* @__PURE__ */ R.createElement("a", { href: agentLink("home") }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: "home" }), tr("Dashboard", "\u09A1\u09CD\u09AF\u09BE\u09B6\u09AC\u09CB\u09B0\u09CD\u09A1"), " \u2192"), /* @__PURE__ */ R.createElement("a", { href: agentLink("market") }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: "market" }), tr("P2P market", "P2P \u09AC\u09BE\u099C\u09BE\u09B0"), " \u2192")), /* @__PURE__ */ R.createElement("details", { className: "agent-box", open, onToggle: (e) => {
    if (e.target === e.currentTarget) toggle(e.currentTarget.open);
  } }, /* @__PURE__ */ R.createElement("summary", null, expanded && a ? tr("Application & verification", "\u0986\u09AC\u09C7\u09A6\u09A8 \u0993 \u09AF\u09BE\u099A\u09BE\u0987") : a ? tr("Agent centre", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09B8\u09C7\u09A8\u09CD\u099F\u09BE\u09B0") : tr("Become a BAC agent", "BAC \u098F\u099C\u09C7\u09A8\u09CD\u099F \u09B9\u09CB\u09A8"), /* @__PURE__ */ R.createElement("span", null, a?.status || tr("Apply now", "\u0986\u09AC\u09C7\u09A6\u09A8 \u0995\u09B0\u09C1\u09A8"))), /* @__PURE__ */ R.createElement("div", { className: "agent-content" }, error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), expanded && d && (!a || ["pending", "review", "contacted", "verification", "approved", "rejected"].includes(a.status)) && /* @__PURE__ */ R.createElement(R.Fragment, null, !a && /* @__PURE__ */ R.createElement("div", { className: "apply-benefits" }, [["income", tr("Commission", "\u0995\u09AE\u09BF\u09B6\u09A8")], ["home", tr("Earnings dashboard", "\u0986\u09DF\u09C7\u09B0 \u09B9\u09BF\u09B8\u09BE\u09AC")], ["chat", tr("Order chat", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u099A\u09CD\u09AF\u09BE\u099F")]].map(([k, title]) => /* @__PURE__ */ R.createElement("span", { key: k }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: k }), title))), /* @__PURE__ */ R.createElement("ol", { className: "apply-progress" }, [tr("Apply", "\u0986\u09AC\u09C7\u09A6\u09A8"), tr("Review", "\u09AA\u09B0\u09CD\u09AF\u09BE\u09B2\u09CB\u099A\u09A8\u09BE"), tr("Verify", "\u09AF\u09BE\u099A\u09BE\u0987"), tr("Approved", "\u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09A8")].map((label, i) => /* @__PURE__ */ R.createElement("li", { key: i, "aria-current": stage === i ? "step" : void 0, "data-done": i < stage }, /* @__PURE__ */ R.createElement("b", null, i < stage ? "\u2713" : i + 1), label)))), a && /* @__PURE__ */ R.createElement("div", { className: "application-state" }, a.status === "sandbox" ? tr("Test access only. Identity documents are not needed in sandbox.", "\u09B6\u09C1\u09A7\u09C1 \u099F\u09C7\u09B8\u09CD\u099F \u0985\u09CD\u09AF\u09BE\u0995\u09CD\u09B8\u09C7\u09B8\u0964 \u09B8\u09CD\u09AF\u09BE\u09A8\u09CD\u09A1\u09AC\u0995\u09CD\u09B8\u09C7 \u09AA\u09B0\u09BF\u099A\u09DF\u09AA\u09A4\u09CD\u09B0 \u09AA\u09CD\u09B0\u09DF\u09CB\u099C\u09A8 \u09A8\u09C7\u0987\u0964") : a.status === "pending" ? tr("Application received. Check messages for updates.", "\u0986\u09AC\u09C7\u09A6\u09A8 \u099C\u09AE\u09BE \u09B9\u09DF\u09C7\u099B\u09C7\u0964 \u09AC\u09BE\u09B0\u09CD\u09A4\u09BE\u09DF \u0986\u09AA\u09A1\u09C7\u099F \u09A6\u09C7\u0996\u09C1\u09A8\u0964") : null), d && (!a || a.status === "rejected") && /* @__PURE__ */ R.createElement("form", { className: "ad-form agent-application", onChange: (e) => e.currentTarget.elements.whatsapp.setCustomValidity(""), onSubmit: (e) => {
    e.preventDefault();
    if (closed || busy) return;
    const values = fields(e.currentTarget);
    for (const key2 of Object.keys(values)) values[key2] = values[key2].trim();
    const prefix = phoneCodes[values.phoneRegion] || "";
    delete values.phoneRegion;
    if (values.whatsapp) {
      const digits = values.whatsapp.replace(/[ ()-]/g, "").replace(/^00/, "+");
      values.whatsapp = digits.startsWith("+") ? digits : prefix + digits;
      if (!/^\+[1-9][0-9]{7,14}$/.test(values.whatsapp)) {
        const phone = e.currentTarget.elements.whatsapp;
        phone.setCustomValidity(tr("Select a calling code or enter a full international number (8\u201315 digits).", "\u09A6\u09C7\u09B6\u09C7\u09B0 \u0995\u09CB\u09A1 \u09AC\u09BE\u099B\u09C1\u09A8 \u09AC\u09BE \u0986\u09A8\u09CD\u09A4\u09B0\u09CD\u099C\u09BE\u09A4\u09BF\u0995 \u09A8\u09AE\u09CD\u09AC\u09B0 \u09A6\u09BF\u09A8 (\u09EE\u2013\u09E7\u09EB \u09B8\u0982\u0996\u09CD\u09AF\u09BE)\u0964"));
        phone.reportValidity();
        return;
      }
    }
    if (!values.whatsapp && !values.telegram) {
      fail(tr("Add WhatsApp or Telegram.", "WhatsApp \u0985\u09A5\u09AC\u09BE Telegram \u09A6\u09BF\u09A8\u0964"));
      e.currentTarget.elements.whatsapp.focus();
      return;
    }
    load(values);
  } }, /* @__PURE__ */ R.createElement("strong", { className: "apply-heading" }, tr("Applicant details", "\u0986\u09AC\u09C7\u09A6\u09A8\u0995\u09BE\u09B0\u09C0\u09B0 \u09A4\u09A5\u09CD\u09AF")), /* @__PURE__ */ R.createElement(MarketPicker, { markets: choices.filter((m) => !d.country || m.country === d.country), value: market, onPick: pick, tr }), market && !closed && !d.markets.some((m) => m.country === market) && /* @__PURE__ */ R.createElement("p", { role: "status" }, tr("Applications only. Trading requires market activation and approval.", "\u09B6\u09C1\u09A7\u09C1 \u0986\u09AC\u09C7\u09A6\u09A8 \u09A8\u09C7\u0993\u09DF\u09BE \u09B9\u099A\u09CD\u099B\u09C7\u0964 \u09B2\u09C7\u09A8\u09A6\u09C7\u09A8\u09C7\u09B0 \u099C\u09A8\u09CD\u09AF \u09AC\u09BE\u099C\u09BE\u09B0 \u099A\u09BE\u09B2\u09C1 \u0993 \u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09A8 \u09AA\u09CD\u09B0\u09DF\u09CB\u099C\u09A8\u0964")), closed && /* @__PURE__ */ R.createElement("p", { role: "status" }, tr("Applications are closed for this market.", "\u098F\u0987 \u09A6\u09C7\u09B6\u09C7 \u0986\u09AC\u09C7\u09A6\u09A8 \u09AC\u09A8\u09CD\u09A7 \u09B0\u09DF\u09C7\u099B\u09C7\u0964")), input("name", "Full name", "\u09AA\u09C2\u09B0\u09CD\u09A3 \u09A8\u09BE\u09AE", { minLength: 2, maxLength: 80, autoComplete: "name", placeholder: tr("Your full name", "\u0986\u09AA\u09A8\u09BE\u09B0 \u09AA\u09C1\u09B0\u09CB \u09A8\u09BE\u09AE") }), input("city", "City", "\u09B6\u09B9\u09B0", { maxLength: 70, placeholder: tr("Your city", "\u0986\u09AA\u09A8\u09BE\u09B0 \u09B6\u09B9\u09B0") }), input("language", "Preferred language", "\u09AD\u09BE\u09B7\u09BE", { maxLength: 40, list: "ad-languages", placeholder: tr("Choose or type a language", "\u09AD\u09BE\u09B7\u09BE \u09AC\u09BE\u099B\u09C1\u09A8 \u09AC\u09BE \u09B2\u09BF\u0996\u09C1\u09A8") }), /* @__PURE__ */ R.createElement("datalist", { id: "ad-languages" }, d.markets.find((m) => m.country === (country || d.country))?.languages?.split(",").map((l) => /* @__PURE__ */ R.createElement("option", { key: l }, l))), /* @__PURE__ */ R.createElement("strong", { className: "apply-heading" }, tr("Business details", "\u09AC\u09CD\u09AF\u09AC\u09B8\u09BE\u09B0 \u09A4\u09A5\u09CD\u09AF")), input("business", "Business (optional)", "\u09AA\u09CD\u09B0\u09A4\u09BF\u09B7\u09CD\u09A0\u09BE\u09A8 (\u0990\u099A\u09CD\u099B\u09BF\u0995)", { required: false, minLength: 3, maxLength: 100 }), input("methods", "Payment methods only", "\u09AA\u09C7\u09AE\u09C7\u09A8\u09CD\u099F \u09AA\u09A6\u09CD\u09A7\u09A4\u09BF\u09B0 \u09A8\u09BE\u09AE", { maxLength: 150, list: "apply-methods", placeholder: tr("Names only, no numbers", "\u09B6\u09C1\u09A7\u09C1 \u09AA\u09A6\u09CD\u09A7\u09A4\u09BF\u09B0 \u09A8\u09BE\u09AE") }), /* @__PURE__ */ R.createElement("datalist", { id: "apply-methods" }, methods.map((m) => /* @__PURE__ */ R.createElement("option", { key: m }, m))), input("volume", "Expected BAC / month", "\u09AE\u09BE\u09B8\u09BF\u0995 BAC", { type: "number", min: 1, max: 1e8, placeholder: "1 \u2013 100,000,000" }), /* @__PURE__ */ R.createElement("label", { className: "apply-story" }, tr("Experience (optional)", "\u0985\u09AD\u09BF\u099C\u09CD\u099E\u09A4\u09BE (\u0990\u099A\u09CD\u099B\u09BF\u0995)"), /* @__PURE__ */ R.createElement("textarea", { className: "aa-input", name: "experience", rows: 3, maxLength: 500, placeholder: tr("Tell us about your experience with players or payments.", "\u09AA\u09CD\u09B2\u09C7\u09DF\u09BE\u09B0 \u09AC\u09BE \u09AA\u09C7\u09AE\u09C7\u09A8\u09CD\u099F \u09A8\u09BF\u09DF\u09C7 \u0986\u09AA\u09A8\u09BE\u09B0 \u0985\u09AD\u09BF\u099C\u09CD\u099E\u09A4\u09BE \u09B2\u09BF\u0996\u09C1\u09A8\u0964") })), /* @__PURE__ */ R.createElement("strong", { className: "apply-heading" }, tr("Contact information", "\u09AF\u09CB\u0997\u09BE\u09AF\u09CB\u0997")), /* @__PURE__ */ R.createElement("p", null, tr("Choose a code and enter your WhatsApp number, or paste the full number starting with +. You can also use Telegram only.", "\u0995\u09CB\u09A1 \u09AC\u09C7\u099B\u09C7 WhatsApp \u09A8\u09AE\u09CD\u09AC\u09B0 \u09A6\u09BF\u09A8 \u0985\u09A5\u09AC\u09BE + \u09B8\u09B9 \u09AA\u09C1\u09B0\u09CB \u09A8\u09AE\u09CD\u09AC\u09B0 \u09B2\u09BF\u0996\u09C1\u09A8\u0964 \u09B6\u09C1\u09A7\u09C1 Telegram \u09A6\u09BF\u09B2\u09C7\u0993 \u09B9\u09AC\u09C7\u0964")), /* @__PURE__ */ R.createElement(AgentPhone, { market, tr, bn }), input("telegram", "Telegram", "Telegram", { required: false, pattern: "@?[a-zA-Z0-9_]{5,32}", placeholder: "@username", maxLength: 33 }), /* @__PURE__ */ R.createElement("label", null, /* @__PURE__ */ R.createElement("input", { type: "checkbox", required: true, name: "consent", value: "1" }), tr("I agree to admin contact. Do not send ID documents or passwords.", "\u0985\u09CD\u09AF\u09BE\u09A1\u09AE\u09BF\u09A8\u09C7\u09B0 \u09AF\u09CB\u0997\u09BE\u09AF\u09CB\u0997\u09C7 \u09B8\u09AE\u09CD\u09AE\u09A4\u0964 \u09AA\u09B0\u09BF\u099A\u09DF\u09AA\u09A4\u09CD\u09B0 \u09AC\u09BE \u09AA\u09BE\u09B8\u0993\u09DF\u09BE\u09B0\u09CD\u09A1 \u09AA\u09BE\u09A0\u09BE\u09AC\u09C7\u09A8 \u09A8\u09BE\u0964")), /* @__PURE__ */ R.createElement("button", { type: "submit", className: "aa-btn aa-btn--primary", disabled: busy || closed }, busy ? tr("Submitting\u2026", "\u09AA\u09BE\u09A0\u09BE\u09A8\u09CB \u09B9\u099A\u09CD\u099B\u09C7\u2026") : tr("Submit application \u2192", "\u0986\u09AC\u09C7\u09A6\u09A8 \u09AA\u09BE\u09A0\u09BE\u09A8 \u2192"))), (a || error) && /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => load() }, tr("Refresh status", "\u0985\u09AC\u09B8\u09CD\u09A5\u09BE \u09A6\u09C7\u0996\u09C1\u09A8")), expanded && a && /* @__PURE__ */ R.createElement("a", { className: "thread-jump", href: "#application-chat" }, tr("Messages", "\u09AC\u09BE\u09B0\u09CD\u09A4\u09BE"), " \u2193")), open && a && /* @__PURE__ */ R.createElement(Desk, { id: a.id, bn, tab: "account", applicationStatus: a.status }))), d?.agent && /* @__PURE__ */ R.createElement(Sales, { bn }));
}
function AgentHours({ p, bn, reload }) {
  const [busy, lock] = R.useState(false), [msg, note] = R.useState("");
  const tr = (a, b) => bn ? b : a;
  async function save(e) {
    e.preventDefault();
    const data = fields(e.currentTarget);
    data.work_days = new FormData(e.currentTarget).getAll("work_days").join("");
    if (!data.work_days) return note(tr("Select a working day", "\u0995\u09BE\u099C\u09C7\u09B0 \u09A6\u09BF\u09A8 \u09AC\u09BE\u099B\u09C1\u09A8"));
    lock(true);
    note("");
    try {
      await api(false, "/desk", { ...data, available: !!data.available, holiday: !!data.holiday, action: "availability", agent_id: p.id, version: p.version });
      note(tr("Saved", "\u09B8\u09C7\u09AD \u09B9\u09DF\u09C7\u099B\u09C7"));
      await reload();
    } catch (err) {
      note(err.message);
    } finally {
      lock(false);
    }
  }
  return /* @__PURE__ */ R.createElement("details", { className: "agent-box p2p-hours" }, /* @__PURE__ */ R.createElement("summary", null, tr("Profile & availability", "\u09AA\u09CD\u09B0\u09CB\u09AB\u09BE\u0987\u09B2 \u0993 \u09B8\u09AE\u09DF\u09B8\u09C2\u099A\u09BF"), " \xB7 AG-", p.id), /* @__PURE__ */ R.createElement("div", { className: "agent-content" }, /* @__PURE__ */ R.createElement("strong", null, p.business), /* @__PURE__ */ R.createElement(AgentPerformance, { x: p, bn, full: true }), /* @__PURE__ */ R.createElement("div", { className: "agent-metrics" }, [[tr("Order cap", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09B8\u09C0\u09AE\u09BE"), p.order_cap], [tr("Daily limit", "\u09A6\u09C8\u09A8\u09BF\u0995 \u09B8\u09C0\u09AE\u09BE"), p.daily_limit], [tr("Deposit verified / required", "\u099C\u09BE\u09AE\u09BE\u09A8\u09A4 \u09AF\u09BE\u099A\u09BE\u0987 / \u09AA\u09CD\u09B0\u09DF\u09CB\u099C\u09A8"), p.deposit_verified + " / " + p.deposit_required], ...p.stock == null ? [] : [[p.trial ? tr("Test stock", "\u099F\u09C7\u09B8\u09CD\u099F \u09B8\u09CD\u099F\u0995") : tr("Wallet balance", "\u0993\u09DF\u09BE\u09B2\u09C7\u099F \u09AC\u09CD\u09AF\u09BE\u09B2\u09C7\u09A8\u09CD\u09B8"), p.stock]]].map(([k, v]) => /* @__PURE__ */ R.createElement("div", { key: k }, k, /* @__PURE__ */ R.createElement("strong", null, v, " BAC")))), /* @__PURE__ */ R.createElement("p", null, +p.p2p_enabled ? tr("P2P permission granted", "P2P \u0985\u09A8\u09C1\u09AE\u09A4\u09BF \u09B0\u09DF\u09C7\u099B\u09C7") : tr("P2P permission is off. Only an admin can enable it.", "P2P \u0985\u09A8\u09C1\u09AE\u09A4\u09BF \u09AC\u09A8\u09CD\u09A7\u0964 \u09B6\u09C1\u09A7\u09C1 \u0985\u09CD\u09AF\u09BE\u09A1\u09AE\u09BF\u09A8 \u099A\u09BE\u09B2\u09C1 \u0995\u09B0\u09A4\u09C7 \u09AA\u09BE\u09B0\u09AC\u09C7\u09A8\u0964")), /* @__PURE__ */ R.createElement("form", { key: p.version, onSubmit: save }, /* @__PURE__ */ R.createElement("label", null, tr("Public bio", "\u09AA\u09B0\u09BF\u099A\u09BF\u09A4\u09BF"), /* @__PURE__ */ R.createElement("textarea", { className: "aa-input", name: "public_bio", maxLength: 180, defaultValue: p.public_bio || "" })), /* @__PURE__ */ R.createElement("fieldset", { className: "p2p-days" }, /* @__PURE__ */ R.createElement("legend", null, tr("Working days", "\u0995\u09BE\u099C\u09C7\u09B0 \u09A6\u09BF\u09A8")), dayNames(bn).map((day, i) => /* @__PURE__ */ R.createElement("label", { key: day }, /* @__PURE__ */ R.createElement("input", { type: "checkbox", name: "work_days", value: i + 1, defaultChecked: (p.work_days || "1234567").includes(i + 1) }), day))), !p.trial && /* @__PURE__ */ R.createElement("small", null, tr("Keep Agent Centre visible to receive orders. After 3 minutes without a connection you appear away.", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09AA\u09C7\u09A4\u09C7 \u098F\u099C\u09C7\u09A8\u09CD\u099F \u09B8\u09C7\u09A8\u09CD\u099F\u09BE\u09B0 \u09B8\u09BE\u09AE\u09A8\u09C7 \u09B0\u09BE\u0996\u09C1\u09A8\u0964 \u09E9 \u09AE\u09BF\u09A8\u09BF\u099F \u09B8\u0982\u09AF\u09CB\u0997 \u09A8\u09BE \u09A5\u09BE\u0995\u09B2\u09C7 \u0985\u09AB\u09B2\u09BE\u0987\u09A8 \u09A6\u09C7\u0996\u09BE\u09AC\u09C7\u0964")), /* @__PURE__ */ R.createElement("label", null, tr("Working time zone", "\u0995\u09BE\u099C\u09C7\u09B0 \u09B8\u09AE\u09DF \u0985\u099E\u09CD\u099A\u09B2"), /* @__PURE__ */ R.createElement("select", { className: "aa-input", name: "work_zone", defaultValue: p.work_zone }, [.../* @__PURE__ */ new Set([p.work_zone, "UTC", ...Intl.supportedValuesOf?.("timeZone") || []])].map((z) => /* @__PURE__ */ R.createElement("option", { key: z }, z)))), /* @__PURE__ */ R.createElement("div", { className: "p2p-pair" }, ["opens", "closes"].map((k, i) => /* @__PURE__ */ R.createElement("label", { key: k }, i ? tr("Close", "\u09B6\u09C7\u09B7") : tr("Open", "\u09B6\u09C1\u09B0\u09C1"), /* @__PURE__ */ R.createElement("input", { required: true, className: "aa-input", type: "time", name: k, defaultValue: p[k] })))), /* @__PURE__ */ R.createElement("small", null, tr("Equal times mean all day. Holiday mode pauses new orders.", "\u098F\u0995\u0987 \u09B8\u09AE\u09DF \u09AE\u09BE\u09A8\u09C7 \u09B8\u09BE\u09B0\u09BE\u09A6\u09BF\u09A8\u0964 \u099B\u09C1\u099F\u09BF\u09A4\u09C7 \u09A8\u09A4\u09C1\u09A8 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09AC\u09A8\u09CD\u09A7 \u09A5\u09BE\u0995\u09AC\u09C7\u0964")), /* @__PURE__ */ R.createElement("div", { className: "p2p-pair" }, ["available", "holiday"].map((k, i) => /* @__PURE__ */ R.createElement("label", { key: k }, /* @__PURE__ */ R.createElement("input", { type: "checkbox", name: k, defaultChecked: !!Number(p[k]) }), i ? tr("Holiday", "\u099B\u09C1\u099F\u09BF") : tr("Available", "\u099A\u09BE\u09B2\u09C1")))), /* @__PURE__ */ R.createElement(Btn, { className: "aa-btn aa-btn--primary", disabled: busy, type: "submit" }, tr("Save availability", "\u09B8\u09AE\u09DF \u09B8\u09C7\u09AD \u0995\u09B0\u09C1\u09A8")), /* @__PURE__ */ R.createElement("span", { role: "status" }, msg))));
}
function PayoutAccounts({ bn = document.documentElement.lang.startsWith("bn") }) {
  const tr = (en, bd) => bn ? bd : en;
  const [data, set] = R.useState(null), [busy, lock] = R.useState(false), [error, fail] = R.useState(""), [edit, select] = R.useState(null);
  async function load(body) {
    if (busy) return;
    lock(true);
    fail("");
    try {
      const res = await request("/api/v2/wallet/payout-accounts", body ? { method: "POST", body: JSON.stringify(body) } : {});
      set(res.data ?? res);
      select(null);
      if (body) window.dispatchEvent(new Event("payout-change"));
    } catch (e) {
      fail(e.message || tr("Please try again", "\u0986\u09AC\u09BE\u09B0 \u099A\u09C7\u09B7\u09CD\u099F\u09BE \u0995\u09B0\u09C1\u09A8"));
    } finally {
      lock(false);
    }
  }
  return /* @__PURE__ */ R.createElement("details", { className: "pay-book", onToggle: (e) => {
    if (e.currentTarget.open) load();
    else select(null);
  } }, /* @__PURE__ */ R.createElement("summary", null, tr("P2P payment accounts", "P2P \u09AA\u09C7\u09AE\u09C7\u09A8\u09CD\u099F \u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F")), /* @__PURE__ */ R.createElement("div", { className: "pay-content", "aria-busy": busy }, busy && /* @__PURE__ */ R.createElement("span", { role: "status" }, tr("Loading\u2026", "\u09B2\u09CB\u09A1 \u09B9\u099A\u09CD\u099B\u09C7\u2026")), error && /* @__PURE__ */ R.createElement("div", { role: "alert" }, error, " ", !data && /* @__PURE__ */ R.createElement("button", { onClick: () => load() }, tr("Retry", "\u0986\u09AC\u09BE\u09B0 \u099A\u09C7\u09B7\u09CD\u099F\u09BE \u0995\u09B0\u09C1\u09A8"))), data && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("div", { className: "pay-row" }, /* @__PURE__ */ R.createElement("strong", null, data.country || tr("Set your profile country", "\u09AA\u09CD\u09B0\u09CB\u09AB\u09BE\u0987\u09B2\u09C7 \u09A6\u09C7\u09B6 \u09A6\u09BF\u09A8"), " \xB7 ", data.rows.length, "/10"), !!data.methods.length && !edit && data.rows.length < 10 && /* @__PURE__ */ R.createElement("button", { className: "aa-btn aa-btn--primary", disabled: busy, onClick: () => select({}) }, "+ ", tr("Add account", "\u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F \u09AF\u09CB\u0997 \u0995\u09B0\u09C1\u09A8"))), !data.methods.length && /* @__PURE__ */ R.createElement("small", null, tr("No payout methods enabled for this market.", "\u098F\u0987 \u09A6\u09C7\u09B6\u09C7 \u09AA\u09C7\u09AE\u09C7\u09A8\u09CD\u099F \u09AE\u09BE\u09A7\u09CD\u09AF\u09AE \u099A\u09BE\u09B2\u09C1 \u09A8\u09C7\u0987\u0964")), edit && /* @__PURE__ */ R.createElement("form", { key: edit.id || 0, onSubmit: (e) => {
    e.preventDefault();
    load({ ...Object.fromEntries(new FormData(e.currentTarget)), action: edit.id ? "edit" : "add", ...edit.id ? { id: edit.id } : {} });
  } }, /* @__PURE__ */ R.createElement("label", null, tr("Method", "\u09AE\u09BE\u09A7\u09CD\u09AF\u09AE"), /* @__PURE__ */ R.createElement("select", { className: "aa-input", name: "method", required: true, defaultValue: edit.method || "" }, /* @__PURE__ */ R.createElement("option", { value: "", disabled: true }, tr("Choose method", "\u09AE\u09BE\u09A7\u09CD\u09AF\u09AE \u09AC\u09BE\u099B\u09C1\u09A8")), data.methods.map((m) => /* @__PURE__ */ R.createElement("option", { key: m }, m)))), /* @__PURE__ */ R.createElement("label", null, tr("Account holder", "\u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F\u09C7\u09B0 \u09A8\u09BE\u09AE"), /* @__PURE__ */ R.createElement("input", { name: "holder", className: "aa-input", required: true, maxLength: 100, defaultValue: edit.holder })), /* @__PURE__ */ R.createElement("label", null, tr("Account number or ID", "\u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F \u09A8\u09AE\u09CD\u09AC\u09B0 \u09AC\u09BE \u0986\u0987\u09A1\u09BF"), /* @__PURE__ */ R.createElement("input", { name: "account", className: "aa-input", required: true, autoComplete: "off", minLength: 5, maxLength: 64, placeholder: edit.id ? tr("Re-enter account", "\u0986\u09AC\u09BE\u09B0 \u09A8\u09AE\u09CD\u09AC\u09B0 \u09A6\u09BF\u09A8") : "" })), /* @__PURE__ */ R.createElement("small", null, tr("Use your own account. Never enter a PIN or OTP.", "\u09A8\u09BF\u099C\u09C7\u09B0 \u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F \u09A6\u09BF\u09A8\u0964 PIN \u09AC\u09BE OTP \u09A6\u09C7\u09AC\u09C7\u09A8 \u09A8\u09BE\u0964")), /* @__PURE__ */ R.createElement("div", { className: "pay-row" }, /* @__PURE__ */ R.createElement("button", { className: "aa-btn aa-btn--primary", disabled: busy }, tr("Save account", "\u09B8\u09C7\u09AD \u0995\u09B0\u09C1\u09A8")), /* @__PURE__ */ R.createElement("button", { type: "button", disabled: busy, onClick: () => select(null) }, tr("Cancel", "\u09AC\u09BE\u09A4\u09BF\u09B2")))), data.rows.map((row) => /* @__PURE__ */ R.createElement("div", { className: "pay-item", key: row.id }, /* @__PURE__ */ R.createElement("strong", null, row.method, " \xB7 \u2022\u2022\u2022\u2022 ", row.last, " ", !row.available ? tr("Unavailable", "\u09AC\u09A8\u09CD\u09A7") : row.primary ? tr("\u2713 Default", "\u2713 \u09A1\u09BF\u09AB\u09B2\u09CD\u099F") : ""), /* @__PURE__ */ R.createElement("span", null, row.holder), !edit && /* @__PURE__ */ R.createElement("div", { className: "pay-row" }, !row.primary && row.available && /* @__PURE__ */ R.createElement("button", { disabled: busy, onClick: () => load({ id: row.id, action: "default" }) }, tr("Make default", "\u09A1\u09BF\u09AB\u09B2\u09CD\u099F \u0995\u09B0\u09C1\u09A8")), !!data.methods.length && /* @__PURE__ */ R.createElement("button", { disabled: busy, onClick: () => select(row) }, tr("Edit", "\u09B8\u09AE\u09CD\u09AA\u09BE\u09A6\u09A8\u09BE")), /* @__PURE__ */ R.createElement("button", { disabled: busy, onClick: () => {
    if (confirm(tr("Delete this account?", "\u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F \u09AE\u09C1\u099B\u09AC\u09C7\u09A8?"))) load({ id: row.id, action: "delete" });
  } }, tr("Delete", "\u09AE\u09C1\u099B\u09C1\u09A8"))))))));
}
export {
  AgentPanel,
  AgentPortal,
  PayoutAccounts
};
