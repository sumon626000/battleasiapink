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
function Desk({ admin = false, customer = false, id, bn = false, refresh, tab = "", queue = "", applicationStatus = "" }) {
  const [data, set] = R.useState(null), [error, fail] = R.useState(""), [busy, lock] = R.useState(false), [page, go] = R.useState(1), [oid, select] = R.useState(0);
  const tr = (en, bd) => bn ? bd : en;
  const dashboard = !!tab && tab !== "account";
  const showOrders = tab !== "account" && tab !== "home";
  const typed = R.useRef(0), seq = R.useRef(0), pin = R.useRef();
  async function load() {
    const n = ++seq.current;
    try {
      const d = await api(admin, "/desk?queue=" + encodeURIComponent(queue) + "&tab=" + encodeURIComponent(tab) + "&viewing=" + Number((!!oid || !dashboard) && !document.hidden && document.hasFocus()) + "&agent_id=" + id + "&page=" + page + (oid ? "&order_id=" + oid : ""));
      if (n === seq.current) {
        set(d);
        fail((previous) => previous.startsWith("Refresh failed") ? "" : previous);
      }
    } catch (e) {
      if (n === seq.current) {
        set(null);
        fail("Refresh failed \xB7 " + e.message);
      }
    }
  }
  R.useEffect(() => {
    load();
    const timer = setInterval(() => {
      if (!document.hidden) load();
    }, oid ? 6e3 : 12e3);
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
  const action = (k, label, reason = false) => /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => {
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
  return /* @__PURE__ */ R.createElement("div", { className: "ad-stack" }, error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), !dashboard && data?.security && /* @__PURE__ */ R.createElement("section", { className: "ad-stack" }, /* @__PURE__ */ R.createElement("strong", null, tr("Account security", "\u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F \u09B8\u09C1\u09B0\u0995\u09CD\u09B7\u09BE")), /* @__PURE__ */ R.createElement("div", { className: "agent-checks" }, [["email", tr("Email", "\u0987\u09AE\u09C7\u0987\u09B2")], ["phone", tr("Phone", "\u09AB\u09CB\u09A8")], ["twoFactor", "2FA"], ["walletPin", "Wallet PIN"], ["country", tr("Country", "\u09A6\u09C7\u09B6")]].map(([k, label]) => /* @__PURE__ */ R.createElement("span", { key: k, "data-check": data.security[k] ? "ready" : "missing" }, data.security[k] ? "\u2713" : "\u25CB", " ", label)), /* @__PURE__ */ R.createElement("span", null, "KYC \xB7 ", data.security.kyc)), !data.accessReady && /* @__PURE__ */ R.createElement("small", null, tr("Access requires verified account details, an active PIN, 2FA and admin approval.", "\u09AA\u09CD\u09B0\u09AC\u09C7\u09B6\u09C7\u09B0 \u099C\u09A8\u09CD\u09AF \u0985\u09CD\u09AF\u09BE\u0995\u09BE\u0989\u09A8\u09CD\u099F \u09AF\u09BE\u099A\u09BE\u0987, \u09B8\u0995\u09CD\u09B0\u09BF\u09DF PIN, 2FA \u0993 \u0985\u09CD\u09AF\u09BE\u09A1\u09AE\u09BF\u09A8 \u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09A8 \u09A6\u09B0\u0995\u09BE\u09B0\u0964")), ["none", "rejected"].includes(data.security.kyc) && /* @__PURE__ */ R.createElement("form", { onSubmit: submitAge }, /* @__PURE__ */ R.createElement("label", null, tr("Date of birth \xB7 18+", "\u099C\u09A8\u09CD\u09AE\u09A4\u09BE\u09B0\u09BF\u0996 \xB7 \u09E7\u09EE+"), /* @__PURE__ */ R.createElement("input", { name: "dateOfBirth", className: "aa-input", required: true, type: "date" })), /* @__PURE__ */ R.createElement(Btn, { type: "submit", disabled: busy }, tr("Submit for age review", "\u09AC\u09DF\u09B8 \u09AF\u09BE\u099A\u09BE\u0987\u09DF\u09C7\u09B0 \u099C\u09A8\u09CD\u09AF \u09AA\u09BE\u09A0\u09BE\u09A8"))), !["sandbox", "suspended", "frozen", "rejected"].includes(applicationStatus) && ["pending", "approved"].includes(data.security.kyc) && /* @__PURE__ */ R.createElement(Identity, { bn, id, status: data.security.identity, refresh: load }), /* @__PURE__ */ R.createElement("details", null, /* @__PURE__ */ R.createElement("summary", null, tr("Recent sign-ins", "\u09B8\u09BE\u09AE\u09CD\u09AA\u09CD\u09B0\u09A4\u09BF\u0995 \u09B2\u0997\u0987\u09A8")), data.logins.length === 0 && /* @__PURE__ */ R.createElement("small", null, tr("No sign-in history", "\u09B2\u0997\u0987\u09A8 \u0987\u09A4\u09BF\u09B9\u09BE\u09B8 \u09A8\u09C7\u0987")), data.logins.map((l, i) => /* @__PURE__ */ R.createElement("p", { key: i }, l.created_at, " \xB7 ", [l.browser, l.os, l.country].filter(Boolean).join(" \xB7 "), " \xB7 ", Number(l.success) ? tr("Successful", "\u09B8\u09AB\u09B2") : tr("Incomplete", "\u0985\u09B8\u09AE\u09CD\u09AA\u09C2\u09B0\u09CD\u09A3"))))), dashboard && !data && !error && /* @__PURE__ */ R.createElement("p", { role: "status" }, "Loading\u2026"), dashboard && data && !orders && /* @__PURE__ */ R.createElement("strong", null, "Access restricted. Check account security in Shop."), /* @__PURE__ */ R.createElement("div", { className: o && showOrders ? "ad-split" : "ad-pass" }, orders && /* @__PURE__ */ R.createElement(R.Fragment, null, !dashboard && /* @__PURE__ */ R.createElement("strong", { className: "ad-notice" }, tr("Sandbox only \xB7 No real BAC or money. Never send funds.", "\u09B6\u09C1\u09A7\u09C1 \u09AA\u09B0\u09C0\u0995\u09CD\u09B7\u09BE \xB7 \u0986\u09B8\u09B2 BAC \u09A8\u09DF\u0964 \u099F\u09BE\u0995\u09BE \u09AA\u09BE\u09A0\u09BE\u09AC\u09C7\u09A8 \u09A8\u09BE\u0964")), /* @__PURE__ */ R.createElement("div", { className: dashboard && inc && ["home", "income"].includes(tab) ? "ad-summary" : "ad-pass" }, dashboard && inc && ["home", "income"].includes(tab) && /* @__PURE__ */ R.createElement("section", { className: "ad-stack" }, /* @__PURE__ */ R.createElement(Portfolio, { data, tab, bn })), !dashboard && inc && /* @__PURE__ */ R.createElement("div", { className: "agent-metrics" }, [["Available", data.stock], ["Reserved", data.reserved], ["Disputed", data.disputes], ["Volume", inc.volume || 0], ["Commission", inc.units / 1e4], ["Unsettled", inc.unpaid / 1e4]].map(([k, v]) => /* @__PURE__ */ R.createElement("div", { key: k }, k, /* @__PURE__ */ R.createElement("strong", null, v)))), inc && data.periods && (!dashboard || ["income", "home"].includes(tab)) && /* @__PURE__ */ R.createElement(Revenue, { data, bn })), showOrders && /* @__PURE__ */ R.createElement("div", { className: "ad-stack" }, data.pinRequired && (customer && !oid || o?.status === "paid" && !payer) && /* @__PURE__ */ R.createElement("label", null, "Wallet PIN", /* @__PURE__ */ R.createElement("input", { ref: pin, type: "password", autoComplete: "off", inputMode: "numeric", className: "aa-input" })), customer && !oid && /* @__PURE__ */ R.createElement("form", { onSubmit: (e) => {
    e.preventDefault();
    const f = e.currentTarget;
    send("create", { ...fields(f), request_id: crypto.randomUUID() }, f);
  } }, /* @__PURE__ */ R.createElement("label", null, "Test order", /* @__PURE__ */ R.createElement("select", { name: "side", className: "aa-input" }, /* @__PURE__ */ R.createElement("option", { value: "buy" }, "Buy BAC"), /* @__PURE__ */ R.createElement("option", { value: "sell" }, "Sell BAC"))), /* @__PURE__ */ R.createElement("label", null, "Test BAC", /* @__PURE__ */ R.createElement("input", { className: "aa-input", type: "number", required: true, name: "amount", min: "1", max: "400000" })), /* @__PURE__ */ R.createElement(Btn, { type: "submit", disabled: busy }, "Reserve")), /* @__PURE__ */ R.createElement("div", { className: "agent-line order-heading" }, /* @__PURE__ */ R.createElement("strong", null, tab === "chat" ? tr("Order chats", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u099A\u09CD\u09AF\u09BE\u099F") : tr("Orders", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0"), " \xB7 ", orders.total), /* @__PURE__ */ R.createElement("small", { className: "ad-pill", "data-online": live }, live ? tr("\u25CF Connected", "\u25CF \u09B8\u0982\u09AF\u09C1\u0995\u09CD\u09A4") : tr("Auto refresh", "\u09B8\u09CD\u09AC\u09DF\u0982\u0995\u09CD\u09B0\u09BF\u09DF \u0986\u09AA\u09A1\u09C7\u099F")), !customer && !oid && orders.total > 0 && /* @__PURE__ */ R.createElement(Btn, { onClick: download }, tr("CSV \xB7 Page", "CSV \xB7 \u09AA\u09C3\u09B7\u09CD\u09A0\u09BE"), " ", page)), !orders.total && /* @__PURE__ */ R.createElement("div", { className: "ad-notice desk-empty" }, /* @__PURE__ */ R.createElement("strong", null, tab === "chat" ? tr("No conversations yet", "\u098F\u0996\u09A8\u0993 \u0995\u09CB\u09A8\u09CB \u099A\u09CD\u09AF\u09BE\u099F \u09A8\u09C7\u0987") : tr("No orders yet", "\u098F\u0996\u09A8\u0993 \u0995\u09CB\u09A8\u09CB \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u09A8\u09C7\u0987")), /* @__PURE__ */ R.createElement("span", null, tab === "chat" ? tr("Each order has its own chat. New conversations appear here.", "\u09AA\u09CD\u09B0\u09A4\u09BF\u099F\u09BF \u0985\u09B0\u09CD\u09A1\u09BE\u09B0\u09C7\u09B0 \u099A\u09CD\u09AF\u09BE\u099F \u098F\u0996\u09BE\u09A8\u09C7 \u09A6\u09C7\u0996\u09BE \u09AF\u09BE\u09AC\u09C7\u0964") : tr("New orders appear here automatically.", "\u09A8\u09A4\u09C1\u09A8 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u098F\u0996\u09BE\u09A8\u09C7 \u09A8\u09BF\u099C\u09C7 \u09A5\u09C7\u0995\u09C7\u0987 \u09A6\u09C7\u0996\u09BE \u09AF\u09BE\u09AC\u09C7\u0964"))), !oid && orders.data.map((x) => /* @__PURE__ */ R.createElement(Btn, { key: x.id, className: "ad-order", onClick: () => {
    set(null);
    select(x.id);
  } }, /* @__PURE__ */ R.createElement("span", null, "#", x.id, " \xB7 ", x.side, +x.unread > 0 && /* @__PURE__ */ R.createElement("b", { className: "order-new" }, x.unread, " ", tr("new", "\u09A8\u09A4\u09C1\u09A8"))), /* @__PURE__ */ R.createElement("strong", null, tab === "chat" ? x.last_chat || tr("Start chat", "\u099A\u09CD\u09AF\u09BE\u099F \u09B6\u09C1\u09B0\u09C1 \u0995\u09B0\u09C1\u09A8") : tab === "income" ? (x.status === "completed" ? x.commission_units / 1e4 : 0) + " BAC" : x.amount + " BAC"), /* @__PURE__ */ R.createElement("span", { "data-state": x.status }, x.settled_at ? tr("Credited", "\u099C\u09AE\u09BE \u09B9\u09DF\u09C7\u099B\u09C7") : tab === "income" && x.status === "completed" && x.commission_units > 0 && !x.requested_at ? tr("Requestable", "\u0986\u09AC\u09C7\u09A6\u09A8\u09AF\u09CB\u0997\u09CD\u09AF") : x.status, x.requested_at && !x.settled_at ? " \xB7 " + tr("Requested", "\u0985\u09A8\u09C1\u09B0\u09CB\u09A7 \u0995\u09B0\u09BE \u09B9\u09DF\u09C7\u099B\u09C7") : "", " \u2192"))), !oid && /* @__PURE__ */ R.createElement(Pager, { list: orders, change: (p) => {
    select(0);
    go(p);
  } }), oid > 0 && /* @__PURE__ */ R.createElement(Btn, { onClick: () => {
    set(null);
    select(0);
  } }, "\u2190 Back"), o && /* @__PURE__ */ R.createElement("div", { className: "ad-stack" }, /* @__PURE__ */ R.createElement("strong", null, "#", oid, " \xB7 ", o.status, " \xB7 ", o.amount, " BAC"), o.status === "reserved" && /* @__PURE__ */ R.createElement(TrialClock, { until: o.expires_at }), /* @__PURE__ */ R.createElement(Proof, { key: oid, o, send, busy, payer: !admin && payer, view: () => api(admin, "/desk", { agent_id: id, order_id: oid, action: "viewProof" }) }), /* @__PURE__ */ R.createElement(Btn, { onClick: () => printReport("Trial receipt #" + oid, [o.created_at, o.side + " \xB7 " + o.amount + " BAC", o.status, o.resolution || ""]) }, "Receipt \xB7 Print / PDF"), !customer && !admin && o.status === "completed" && /* @__PURE__ */ R.createElement("section", { className: "settlement-panel" }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, tr("Order commission", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u0995\u09AE\u09BF\u09B6\u09A8")), /* @__PURE__ */ R.createElement("span", { className: "market-stock" }, /* @__PURE__ */ R.createElement("img", { width: "21", height: "21", src: "/assets/bac-coin.webp?v=13", alt: "" }), (Number(o.commission_units || 0) / 1e4).toLocaleString(bn ? "bn-BD" : "en-US", { maximumFractionDigits: 4 }), " BAC")), o.settled_at ? /* @__PURE__ */ R.createElement("strong", { className: "settled" }, tr("Credited", "\u099C\u09AE\u09BE \u09B9\u09DF\u09C7\u099B\u09C7"), " \xB7 ", o.settled_at) : o.requested_at ? /* @__PURE__ */ R.createElement("span", null, tr("Awaiting admin approval", "\u0985\u09CD\u09AF\u09BE\u09A1\u09AE\u09BF\u09A8 \u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09A8\u09C7\u09B0 \u0985\u09AA\u09C7\u0995\u09CD\u09B7\u09BE\u09DF"), " \xB7 ", o.requested_at) : o.commission_units > 0 ? /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("small", null, tr("Admin approval credits your test commission wallet.", "\u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09A8\u09C7\u09B0 \u09AA\u09B0 \u0986\u09AA\u09A8\u09BE\u09B0 \u099F\u09C7\u09B8\u09CD\u099F \u0995\u09AE\u09BF\u09B6\u09A8 \u0993\u09DF\u09BE\u09B2\u09C7\u099F\u09C7 \u099C\u09AE\u09BE \u09B9\u09AC\u09C7\u0964")), data.pinRequired && /* @__PURE__ */ R.createElement("label", null, tr("Wallet PIN", "\u0993\u09DF\u09BE\u09B2\u09C7\u099F PIN"), /* @__PURE__ */ R.createElement("input", { ref: pin, type: "password", autoComplete: "off", inputMode: "numeric", className: "aa-input" })), action("requestSettlement", tr("Request settlement", "\u0995\u09AE\u09BF\u09B6\u09A8\u09C7\u09B0 \u0986\u09AC\u09C7\u09A6\u09A8"))) : /* @__PURE__ */ R.createElement("small", null, tr("No commission on this order.", "\u098F\u0987 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0\u09C7 \u0995\u09AE\u09BF\u09B6\u09A8 \u09A8\u09C7\u0987\u0964"))), admin && o.requested_at && !o.settled_at && /* @__PURE__ */ R.createElement("small", null, "Settlement requested \xB7 ", o.requested_at), admin && /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => send("moderate", { locked: !Number(o.chat_locked) }) }, Number(o.chat_locked) ? "Reopen chat" : "Pause chat"), Number(o.chat_locked) > 0 && /* @__PURE__ */ R.createElement("strong", null, "Messaging paused by support"), o.resolution && /* @__PURE__ */ R.createElement("p", { className: "order-resolution" }, o.resolution), !admin && ["reserved", "paid"].includes(o.status) && /* @__PURE__ */ R.createElement(OrderDispute, { key: oid, id: oid, tr, busy, send }), /* @__PURE__ */ R.createElement("div", { className: "ad-actions" }, !admin && o.status === "reserved" && payer && Date.parse(o.expires_at) > Date.now() && action("paid", "Simulate payment"), !admin && o.status === "reserved" && (payer || Date.parse(o.expires_at) <= Date.now()) && action("cancel", "Cancel reservation"), !admin && o.status === "paid" && !payer && action("release", "Confirm receipt & release"), admin && ["reserved", "paid"].includes(o.status) && action("dispute", "Open dispute", true), admin && o.status === "disputed" && /* @__PURE__ */ R.createElement(R.Fragment, null, action("release", "Release", true), action("cancel", "Refund", true)), admin && o.status === "completed" && o.requested_at && !o.settled_at && action("settle", "Mark commission settled"), customer && o.status === "completed" && !o.rating && [1, 2, 3, 4, 5].map((n) => /* @__PURE__ */ R.createElement(Btn, { key: n, disabled: busy, onClick: () => send("rate", { rating: n }) }, n, " \u2605")))))), (!dashboard || !!o) && data?.messages && /* @__PURE__ */ R.createElement("div", { className: "ad-stack ad-thread", key: oid }, /* @__PURE__ */ R.createElement("strong", null, oid ? "Order #" + oid : tr("Application messages", "\u0986\u09AC\u09C7\u09A6\u09A8\u09C7\u09B0 \u09AC\u09BE\u09B0\u09CD\u09A4\u09BE")), /* @__PURE__ */ R.createElement(ChatLog, { key: oid, last: data.messages.at(-1)?.id }, !data.messages.length && /* @__PURE__ */ R.createElement("small", null, tr("No messages yet", "\u098F\u0996\u09A8\u0993 \u0995\u09CB\u09A8\u09CB \u09AC\u09BE\u09B0\u09CD\u09A4\u09BE \u09A8\u09C7\u0987")), data.messages.map((m) => /* @__PURE__ */ R.createElement("p", { key: m.id, "data-self": m.role === (admin ? "admin" : customer ? "customer" : "agent") }, /* @__PURE__ */ R.createElement("b", null, Number(m.private) ? "Private note" : m.role), " \xB7 ", m.created_at, m.seen_at ? " \xB7 Seen" : "", /* @__PURE__ */ R.createElement("br", null), m.body, !!Number(m.attached) && /* @__PURE__ */ R.createElement(ChatImage, { view: () => api(admin, "/desk", { agent_id: id, order_id: oid, action: "viewImage", message_id: m.id }) })))), data.typing && /* @__PURE__ */ R.createElement("small", { role: "status" }, "Typing\u2026"), (admin || !Number(o?.chat_locked)) && /* @__PURE__ */ R.createElement("form", { className: "chat-compose", onSubmit: postMessage }, /* @__PURE__ */ R.createElement("label", null, tr("Message \xB7 Never share OTP or PIN", "\u09AC\u09BE\u09B0\u09CD\u09A4\u09BE \xB7 OTP \u09AC\u09BE PIN \u09A6\u09C7\u09AC\u09C7\u09A8 \u09A8\u09BE"), /* @__PURE__ */ R.createElement("textarea", { onChange: () => {
    if (oid && !admin && Date.now() - typed.current > 9e3) {
      typed.current = Date.now();
      api(false, "/desk", { agent_id: id, order_id: oid, action: "typing" }).catch(() => {
      });
    }
  }, placeholder: tr("Write a message\u2026", "\u09AC\u09BE\u09B0\u09CD\u09A4\u09BE \u09B2\u09BF\u0996\u09C1\u09A8\u2026"), className: "aa-input", name: "body", required: true, maxLength: "1000" })), oid > 0 && /* @__PURE__ */ R.createElement(ChatAttachment, { bn }), admin && /* @__PURE__ */ R.createElement("label", null, /* @__PURE__ */ R.createElement("input", { type: "checkbox", name: "private", value: "1" }), "Private note"), /* @__PURE__ */ R.createElement(Btn, { type: "submit", disabled: busy }, tr("Send", "\u09AA\u09BE\u09A0\u09BE\u09A8"))))));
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
function ChatLog({ last, children }) {
  const box = R.useRef(null), follow = R.useRef(true);
  R.useLayoutEffect(() => {
    if (follow.current) box.current.scrollTop = box.current.scrollHeight;
  }, [last]);
  return /* @__PURE__ */ R.createElement("div", { ref: box, role: "log", tabIndex: 0, className: "ad-chat", onScroll: ({ currentTarget: t }) => {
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
  return /* @__PURE__ */ R.createElement("div", { className: "chat-file" }, /* @__PURE__ */ R.createElement("label", null, tr("Attach image", "\u099B\u09AC\u09BF \u09AF\u09C1\u0995\u09CD\u09A4 \u0995\u09B0\u09C1\u09A8"), " \xB7 JPG, PNG, WebP \xB7 1 MB", /* @__PURE__ */ R.createElement("input", { ref: field, type: "file", name: "file", accept: "image/png,image/jpeg,image/webp", onChange: pick })), preview && /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("img", { src: preview, alt: tr("Attachment preview", "\u099B\u09AC\u09BF\u09B0 \u09AA\u09CD\u09B0\u09BF\u09AD\u09BF\u0989"), onError: () => {
    clear();
    fail(tr("Invalid image", "\u099B\u09AC\u09BF\u099F\u09BF \u09B8\u09A0\u09BF\u0995 \u09A8\u09DF"));
  } }), /* @__PURE__ */ R.createElement(Btn, { onClick: clear }, tr("Remove", "\u09B8\u09B0\u09BE\u09A8"))), error && /* @__PURE__ */ R.createElement("small", { role: "alert" }, error));
}
function OrderDispute({ id, tr, busy, send }) {
  const [reason, setReason] = R.useState("");
  const box = R.useRef(null);
  const count = reason.trim().length;
  return /* @__PURE__ */ R.createElement("details", { ref: box, className: "order-dispute" }, /* @__PURE__ */ R.createElement("summary", null, tr("Open dispute", "\u0985\u09AD\u09BF\u09AF\u09CB\u0997 \u0995\u09B0\u09C1\u09A8"), " \xB7 #", id), /* @__PURE__ */ R.createElement("form", { onSubmit: (event) => {
    event.preventDefault();
    if (!busy && count >= 4 && confirm(tr("Submit dispute for order", "\u098F\u0987 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0\u09C7 \u0985\u09AD\u09BF\u09AF\u09CB\u0997 \u099C\u09AE\u09BE \u09A6\u09C7\u09AC\u09C7\u09A8") + " #" + id + "?")) send("dispute", { reason: reason.trim() });
  } }, /* @__PURE__ */ R.createElement("label", { htmlFor: "order-reason" }, tr("What went wrong?", "\u0995\u09C0 \u09B8\u09AE\u09B8\u09CD\u09AF\u09BE \u09B9\u09DF\u09C7\u099B\u09C7?")), /* @__PURE__ */ R.createElement("small", { id: "reason-note" }, tr("Both parties can read this. Never include passwords, PINs or OTPs.", "\u0989\u09AD\u09DF \u09AA\u0995\u09CD\u09B7\u0987 \u09A6\u09C7\u0996\u09A4\u09C7 \u09AA\u09BE\u09B0\u09AC\u09C7\u09A8\u0964 \u09AA\u09BE\u09B8\u0993\u09DF\u09BE\u09B0\u09CD\u09A1, PIN \u09AC\u09BE OTP \u09B2\u09BF\u0996\u09AC\u09C7\u09A8 \u09A8\u09BE\u0964")), /* @__PURE__ */ R.createElement("textarea", { id: "order-reason", rows: "3", required: true, minLength: 4, maxLength: 200, "aria-describedby": "reason-note reason-size", disabled: busy, value: reason, onChange: (e) => setReason(e.target.value) }), /* @__PURE__ */ R.createElement("small", { id: "reason-size" }, tr("Minimum 4 characters", "\u0985\u09A8\u09CD\u09A4\u09A4 \u09EA \u0985\u0995\u09CD\u09B7\u09B0"), " \xB7 ", reason.length, "/200"), /* @__PURE__ */ R.createElement("div", { className: "ad-actions" }, /* @__PURE__ */ R.createElement("button", { type: "button", disabled: busy, onClick: () => {
    setReason("");
    box.current.open = false;
    box.current.querySelector("summary").focus();
  } }, tr("Cancel", "\u09AC\u09BE\u09A4\u09BF\u09B2")), /* @__PURE__ */ R.createElement("button", { type: "submit", disabled: busy || count < 4 }, tr("Submit dispute", "\u099C\u09AE\u09BE \u09A6\u09BF\u09A8")))));
}
function TrialClock({ until }) {
  const [now, tick] = R.useState(Date.now);
  R.useEffect(() => {
    const timer = setInterval(() => tick(Date.now()), 1e3);
    return () => clearInterval(timer);
  }, []);
  const left = Math.max(0, Math.ceil((Date.parse(until) - now) / 1e3));
  return /* @__PURE__ */ R.createElement("small", { role: "timer" }, left ? "Time left \xB7 " + Math.floor(left / 60) + ":" + String(left % 60).padStart(2, "0") : "Payment window closed");
}
function printReport(title, lines) {
  const win = window.open("", "_blank");
  if (!win) return;
  win.document.title = title;
  const h = win.document.createElement("h1");
  h.textContent = "BattleAsia \xB7 " + title;
  win.document.body.style.cssText = "font:16px/1.6 system-ui;color:#271949;margin:40px";
  h.style.color = "#6536b3";
  win.document.body.append(h);
  for (const row of ["Sandbox \xB7 No real payment or BAC transfer", ...lines]) {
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
  const range = days[0][0] + " \u2013 " + data.today;
  function exportWeek() {
    const csv = ["Date,Commission (test BAC)", ...days.map(([day, v]) => day + "," + v.toFixed(4))].join("\r\n");
    const link = document.createElement("a");
    link.href = URL.createObjectURL(new Blob([csv], { type: "text/csv;charset=utf-8" }));
    link.download = "commission-7d-" + data.today + ".csv";
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 2e3);
  }
  return /* @__PURE__ */ R.createElement("div", { className: "ad-stack agent-report" }, /* @__PURE__ */ R.createElement("strong", null, tr("Commission \xB7 BAC", "\u0995\u09AE\u09BF\u09B6\u09A8 \xB7 BAC")), /* @__PURE__ */ R.createElement("div", { className: "agent-metrics" }, totals.map(([k, v]) => /* @__PURE__ */ R.createElement("div", { key: k }, bn ? labels[k] || k : k, /* @__PURE__ */ R.createElement("strong", null, fmt(v / 1e4))))), /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, tr("Last 7 days", "\u0997\u09A4 \u09ED \u09A6\u09BF\u09A8")), /* @__PURE__ */ R.createElement("b", null, fmt(week), " BAC")), /* @__PURE__ */ R.createElement("small", null, range), week > 0 ? /* @__PURE__ */ R.createElement("div", { className: "agent-chart", "aria-label": range }, days.map(([day, v]) => /* @__PURE__ */ R.createElement("div", { key: day, title: day + " \xB7 " + fmt(v) + " BAC" }, /* @__PURE__ */ R.createElement("div", { style: { height: 3 + 70 * v / max, background: "var(--accent)", borderRadius: 6, opacity: v ? 1 : 0.18 } }), day.slice(8)))) : /* @__PURE__ */ R.createElement("small", null, tr("No commission earned in this period.", "\u098F\u0987 \u09B8\u09AE\u09DF\u09C7 \u0995\u09CB\u09A8\u09CB \u0995\u09AE\u09BF\u09B6\u09A8 \u09A8\u09C7\u0987\u0964")), /* @__PURE__ */ R.createElement("details", null, /* @__PURE__ */ R.createElement("summary", null, tr("Daily breakdown", "\u09A6\u09C8\u09A8\u09BF\u0995 \u09B9\u09BF\u09B8\u09BE\u09AC")), days.map(([day, v]) => /* @__PURE__ */ R.createElement("div", { className: "agent-line", key: day }, /* @__PURE__ */ R.createElement("time", null, day), /* @__PURE__ */ R.createElement("b", null, fmt(v), " BAC")))), /* @__PURE__ */ R.createElement("div", { className: "report-actions" }, /* @__PURE__ */ R.createElement(Btn, { onClick: exportWeek }, tr("7-day CSV", "\u09ED \u09A6\u09BF\u09A8\u09C7\u09B0 CSV")), /* @__PURE__ */ R.createElement(Btn, { onClick: () => printReport("Test commission report \xB7 " + data.today, [...totals.map(([k, v]) => k + " \xB7 " + v / 1e4 + " BAC"), ...days.map(([day, v]) => day + " \xB7 " + v + " BAC")]) }, tr("Print / PDF", "\u09AA\u09CD\u09B0\u09BF\u09A8\u09CD\u099F / PDF"))));
}
function Proof({ o, busy, send, view, payer }) {
  const [error, fail] = R.useState(""), [image, set] = R.useState("");
  async function preview() {
    try {
      set((await view()).image);
    } catch (e) {
      fail(e.message);
    }
  }
  function upload(e) {
    const file = e.target.files[0];
    if (!file) return;
    if (file.size > 1048576) return fail("Maximum 1 MB.");
    fail("");
    const reader = new FileReader();
    reader.onload = () => send("proof", { image: reader.result.split(",")[1] });
    reader.onerror = () => fail("Cannot read image.");
    reader.readAsDataURL(file);
  }
  return /* @__PURE__ */ R.createElement("div", null, o.hasProof ? /* @__PURE__ */ R.createElement(Btn, { onClick: () => image ? set("") : preview() }, image ? "Hide proof" : "View proof") : payer && ["reserved", "paid", "disputed"].includes(o.status) && /* @__PURE__ */ R.createElement("label", null, "Test proof \xB7 JPG, PNG, WebP \xB7 80\u20132048 px \xB7 1 MB max \xB7 no personal data", /* @__PURE__ */ R.createElement("input", { type: "file", disabled: busy, accept: "image/png,image/webp,image/jpeg", onChange: upload })), image && /* @__PURE__ */ R.createElement("img", { style: { width: "100%", maxWidth: 540, display: "block" }, src: "data:image/jpeg;base64," + image, alt: "Order payment proof" }), error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error));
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
  const allowed = d?.sandbox && (d?.agent || d?.application?.status === "sandbox");
  const tabs = [["home", tr("Overview", "\u09B8\u09BE\u09B0\u09BE\u0982\u09B6")], ["orders", tr("Orders", "\u0985\u09B0\u09CD\u09A1\u09BE\u09B0")], ["chat", tr("Chat", "\u099A\u09CD\u09AF\u09BE\u099F")], ["income", tr("Earnings", "\u0986\u09DF")], ["market", tr("Market", "\u09AC\u09BE\u099C\u09BE\u09B0")]];
  if (tab === "centre") return /* @__PURE__ */ R.createElement("main", { className: "aa-page aa-page--wide agent-centre" }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("a", { href: "/user/shop" }, "\u2190 ", tr("Back to shop", "\u09B6\u09AA\u09C7 \u09AB\u09BF\u09B0\u09C1\u09A8"))), /* @__PURE__ */ R.createElement("h1", { className: "aa-h1" }, tr("Agent Centre", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09B8\u09C7\u09A8\u09CD\u099F\u09BE\u09B0")), /* @__PURE__ */ R.createElement(AgentPanel, { bn, expanded: true }));
  return /* @__PURE__ */ R.createElement("main", { className: "aa-page aa-page--wide" }, /* @__PURE__ */ R.createElement("div", { className: "agent-box ad-portal", "data-tab": tab }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("a", { href: agentLink("centre") }, "\u2190 ", tr("Agent Centre", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09B8\u09C7\u09A8\u09CD\u099F\u09BE\u09B0")), /* @__PURE__ */ R.createElement("span", { className: "ad-pill" }, "Sandbox \xB7 ", tr("Test BAC only", "\u09B6\u09C1\u09A7\u09C1 \u099F\u09C7\u09B8\u09CD\u099F BAC"))), /* @__PURE__ */ R.createElement("h1", { className: "aa-h1" }, tab === "market" ? tr("Agent marketplace", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09AE\u09BE\u09B0\u09CD\u0995\u09C7\u099F\u09AA\u09CD\u09B2\u09C7\u09B8") : tr("Agent dashboard", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09A1\u09CD\u09AF\u09BE\u09B6\u09AC\u09CB\u09B0\u09CD\u09A1")), error && /* @__PURE__ */ R.createElement("div", { role: "alert", className: "agent-retry" }, /* @__PURE__ */ R.createElement("span", null, error), /* @__PURE__ */ R.createElement(Btn, { onClick: () => retry((n) => n + 1) }, tr("Try again", "\u0986\u09AC\u09BE\u09B0 \u099A\u09C7\u09B7\u09CD\u099F\u09BE \u0995\u09B0\u09C1\u09A8"))), !d && !error && /* @__PURE__ */ R.createElement("p", { role: "status" }, tr("Loading\u2026", "\u09B2\u09CB\u09A1 \u09B9\u099A\u09CD\u099B\u09C7\u2026")), allowed && /* @__PURE__ */ R.createElement("nav", { className: "ad-tabs", "aria-label": tr("Agent", "\u098F\u099C\u09C7\u09A8\u09CD\u099F") }, tabs.map(([v, label]) => /* @__PURE__ */ R.createElement("a", { key: v, href: agentLink(v), "aria-current": tab === v ? "page" : void 0 }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: v }), label))), /* @__PURE__ */ R.createElement("div", { className: "agent-content" }, d && (tab === "market" && d.sandbox ? /* @__PURE__ */ R.createElement(Marketplace, { bn }) : allowed && tabs.some(([t]) => tab === t) ? /* @__PURE__ */ R.createElement(Desk, { id: d.application.id, bn, tab }) : /* @__PURE__ */ R.createElement("p", null, tr("Agent access unavailable. Check your application in Shop.", "\u09B6\u09AA\u09C7 \u0986\u09AC\u09C7\u09A6\u09A8\u09C7\u09B0 \u0985\u09AC\u09B8\u09CD\u09A5\u09BE \u09A6\u09C7\u0996\u09C1\u09A8\u0964"))))));
}
function MarketCard({ x, onPick, bn }) {
  const tr = (a, b) => bn ? b : a;
  return /* @__PURE__ */ R.createElement("article", { className: "ad-card" }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", { className: "ad-business" }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: "market" }), x.business), /* @__PURE__ */ R.createElement("span", { className: "ad-pill", "data-online": !!Number(x.online) }, Number(x.online) ? tr("\u25CF Online", "\u25CF \u0985\u09A8\u09B2\u09BE\u0987\u09A8") : tr("Offline", "\u0985\u09AB\u09B2\u09BE\u0987\u09A8"))), /* @__PURE__ */ R.createElement("small", null, x.country, " \xB7 ", x.language, " \xB7 ", x.methods || "Trial"), /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("b", { className: "market-stock" }, /* @__PURE__ */ R.createElement("img", { src: "/assets/bac-coin.webp?v=13", alt: "", width: "20", height: "20" }), Number(x.stock).toLocaleString(bn ? "bn-BD" : "en-US"), " BAC"), /* @__PURE__ */ R.createElement("small", null, tr("Daily limit", "\u09A6\u09C8\u09A8\u09BF\u0995 \u09B8\u09C0\u09AE\u09BE"), " \xB7 ", x.daily_limit)), x.review_count ? /* @__PURE__ */ R.createElement("details", null, /* @__PURE__ */ R.createElement("summary", null, "\u2605 ", Number(x.rating).toFixed(1), " \xB7 ", x.review_count, " ratings"), x.reviews.map((r, i) => /* @__PURE__ */ R.createElement("p", { key: i }, "\u2605".repeat(r.rating), " \xB7 ", r.updated_at.slice(0, 10)))) : /* @__PURE__ */ R.createElement("small", null, tr("No ratings yet", "\u098F\u0996\u09A8\u0993 \u09B0\u09C7\u099F\u09BF\u0982 \u09A8\u09C7\u0987")), /* @__PURE__ */ R.createElement(Btn, { onClick: onPick }, tr("Buy or sell BAC", "BAC \u0995\u09BF\u09A8\u09C1\u09A8 \u09AC\u09BE \u09AC\u09BF\u0995\u09CD\u09B0\u09BF \u0995\u09B0\u09C1\u09A8"), " \u2192"));
}
function Portfolio({ data, tab, bn }) {
  const tr = (a, b) => bn ? b : a;
  const wallet = tab === "income";
  const fmt = (n) => Number(n).toLocaleString(bn ? "bn-BD" : "en-US", { maximumFractionDigits: 4 });
  const inc = data.income;
  return /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("div", { className: "ad-hero" }, /* @__PURE__ */ R.createElement("div", null, /* @__PURE__ */ R.createElement("small", null, data.business, " \xB7 ", data.country), /* @__PURE__ */ R.createElement("h2", null, tr(wallet ? "Commission wallet" : "Available stock", wallet ? "\u0995\u09AE\u09BF\u09B6\u09A8 \u0993\u09DF\u09BE\u09B2\u09C7\u099F" : "\u09B8\u09CD\u099F\u0995\u09C7\u09B0 \u09AA\u09B0\u09BF\u09AE\u09BE\u09A3")), /* @__PURE__ */ R.createElement("strong", null, fmt(wallet ? data.commissionPaid / 1e4 : data.stock), " ", /* @__PURE__ */ R.createElement("small", null, "BAC")), /* @__PURE__ */ R.createElement("p", null, wallet ? tr("Approved test credits only", "\u09B6\u09C1\u09A7\u09C1 \u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09BF\u09A4 \u099F\u09C7\u09B8\u09CD\u099F \u0995\u09CD\u09B0\u09C7\u09A1\u09BF\u099F") : tr("Daily limit", "\u09A6\u09C8\u09A8\u09BF\u0995 \u09B8\u09C0\u09AE\u09BE") + " \xB7 " + fmt(data.dailyLimit) + " BAC")), /* @__PURE__ */ R.createElement("img", { src: "/assets/bac-coin.webp?v=13", width: "106", height: "106", alt: "" })), /* @__PURE__ */ R.createElement("div", { className: wallet ? "agent-metrics wallet-metrics" : "agent-metrics" }, (wallet ? [[tr("Earned", "\u09AE\u09CB\u099F \u0986\u09DF"), inc.units / 1e4], [tr("Requested", "\u0985\u09A8\u09C1\u09B0\u09CB\u09A7"), data.requested / 1e4], [tr("Available to request", "\u0985\u09A8\u09C1\u09B0\u09CB\u09A7\u09AF\u09CB\u0997\u09CD\u09AF"), (inc.unpaid - data.requested) / 1e4]] : [[tr("Reserved BAC", "\u09B8\u0982\u09B0\u0995\u09CD\u09B7\u09BF\u09A4 BAC"), data.reserved], [tr("Completed", "\u09B8\u09AE\u09CD\u09AA\u09A8\u09CD\u09A8"), inc.total], [tr("Volume \xB7 BAC", "\u09B2\u09C7\u09A8\u09A6\u09C7\u09A8 \xB7 BAC"), inc.volume], [tr("Disputes", "\u0985\u09AD\u09BF\u09AF\u09CB\u0997"), data.disputes]]).map(([k, v]) => /* @__PURE__ */ R.createElement("div", { key: k }, k, /* @__PURE__ */ R.createElement("strong", null, fmt(v || 0))))), wallet && /* @__PURE__ */ R.createElement("small", null, tr("Open a completed order to request its commission. Admin approval credits your test wallet.", "\u0995\u09AE\u09BF\u09B6\u09A8\u09C7\u09B0 \u099C\u09A8\u09CD\u09AF \u09B8\u09AE\u09CD\u09AA\u09A8\u09CD\u09A8 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \u0996\u09C1\u09B2\u09C1\u09A8\u0964 \u0985\u09A8\u09C1\u09AE\u09CB\u09A6\u09A8\u09C7\u09B0 \u09AA\u09B0 \u099F\u09C7\u09B8\u09CD\u099F \u0993\u09DF\u09BE\u09B2\u09C7\u099F\u09C7 \u099C\u09AE\u09BE \u09B9\u09AC\u09C7\u0964")));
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
  const [data, set] = R.useState({ messages: [], files: [], typing: [] }), [error, fail] = R.useState(""), [busy, lock] = R.useState(false);
  const [proof, mark] = R.useState(false), [file, pick] = R.useState(null), [preview, view] = R.useState(null);
  const picker = R.useRef(), box = R.useRef(), form = R.useRef(), dialog = R.useRef(), pending = R.useRef(false), seen = R.useRef(0), typed = R.useRef(0);
  const args = { agent_id: id, order_id: order.id };
  const closed = [data.status, order.status].some((s) => ["completed", "cancelled"].includes(s));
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
      const payload = { ...args, action: send ? "message" : "thread", seen: seen.current };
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
    const timer = setInterval(() => sync(), 6e3);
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
  return /* @__PURE__ */ R.createElement("section", { className: "ad-thread ad-stack mc-panel", "aria-label": "Order chat" }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, "Order chat \xB7 AG-", order.id), /* @__PURE__ */ R.createElement("small", null, closed ? "Read only" : "Private order")), !!data.files.length && /* @__PURE__ */ R.createElement("details", { className: "mc-files", open: admin && order.status === "disputed" || void 0 }, /* @__PURE__ */ R.createElement("summary", null, "Files & evidence (", data.files.length, ")"), data.files.map(fileButton)), /* @__PURE__ */ R.createElement("div", { ref: box, className: "ad-chat mc-log", role: "log", "data-last": data.messages.at(-1)?.id }, !data.messages.length && /* @__PURE__ */ R.createElement("small", null, "Ask about this order. Do not share passwords, PINs, OTPs or ID documents."), data.messages.map((m) => /* @__PURE__ */ R.createElement("p", { key: m.id, "data-self": m.role === role }, /* @__PURE__ */ R.createElement("b", null, m.role === role ? "You" : m.role), m.body && /* @__PURE__ */ R.createElement("span", null, m.body), m.attachment_type && fileButton(m), /* @__PURE__ */ R.createElement("small", null, m.created_at, m.role === role && (m.seen ? " \xB7 Seen" : " \xB7 Sent"))))), /* @__PURE__ */ R.createElement("small", { role: "status" }, !closed && data.typing.length ? data.typing.join(", ") + " typing\u2026" : ""), error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), !closed && /* @__PURE__ */ R.createElement("form", { ref: form, onSubmit: (e) => {
    e.preventDefault();
    sync(true);
  } }, /* @__PURE__ */ R.createElement("textarea", { className: "aa-input", name: "body", "aria-label": "Message", placeholder: "Write a message\u2026", maxLength: 800, disabled: busy, onChange: (e) => {
    typed.current = e.target.value.trim() ? Date.now() : 0;
  } }), /* @__PURE__ */ R.createElement("div", { className: "mc-tools" }, /* @__PURE__ */ R.createElement("label", { className: "mc-picker" }, file ? "Replace file" : "Attach file", /* @__PURE__ */ R.createElement("input", { ref: picker, type: "file", disabled: busy, accept: "image/jpeg,image/png,image/webp,application/pdf", onChange: (e) => {
    const f = e.target.files[0];
    e.target.value = "";
    if (!f) return;
    if (f.size > 1048576 || !f.size || !["image/jpeg", "image/png", "image/webp", "application/pdf"].includes(f.type)) {
      pick(null);
      return fail("Choose a JPG, PNG, WebP or PDF up to 1 MB.");
    }
    pick(f);
    fail("");
  } })), canProve && /* @__PURE__ */ R.createElement(Btn, { className: "mc-proof", "aria-pressed": proof, disabled: busy, onClick: () => {
    mark(!proof);
    if (!proof && !file) picker.current?.click();
  } }, proof ? "\u2713 Payment proof" : "Payment proof"), /* @__PURE__ */ R.createElement(Btn, { className: "mc-send", type: "submit", disabled: busy }, busy ? "Sending\u2026" : "Send")), file && /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("small", null, file.name, " \xB7 ", Math.ceil(file.size / 1024), " KB"), /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => pick(null) }, "Remove")), /* @__PURE__ */ R.createElement("small", null, proof ? "Attach your receipt. Use \u201CI paid\u201D separately to record payment." : "JPG, PNG, WebP or PDF \xB7 1 MB max. Images 80\u20132048 px.")), preview && /* @__PURE__ */ R.createElement("dialog", { ref: dialog, className: "mc-dialog", "aria-label": "Attachment preview", onClose: () => view(null) }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, preview.name), /* @__PURE__ */ R.createElement(Btn, { onClick: () => dialog.current.close() }, "Close")), preview.image ? /* @__PURE__ */ R.createElement("img", { src: preview.url, alt: "Order attachment" }) : /* @__PURE__ */ R.createElement("p", null, "PDF attachment. Download only if you trust the sender."), /* @__PURE__ */ R.createElement("a", { href: preview.url, download: preview.name }, "Download ", preview.image ? "photo" : "PDF")));
}
function ManualOrders({ id, role }) {
  const admin = role === "admin", agent = role === "agent";
  const [data, set] = R.useState(), [error, fail] = R.useState(""), [busy, lock] = R.useState(false), [amount, update] = R.useState(""), [chat, open] = R.useState(0);
  const pin = R.useRef(), seq = R.useRef(0), requestId = R.useRef();
  async function load(page = 1) {
    const n = ++seq.current;
    try {
      const d = await api(admin, "/manual?agent_id=" + id + "&page=" + page);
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
      api(admin, "/manual?agent_id=" + id + "&page=" + page).then((d) => {
        if (seq.current === n) set(d);
      }).catch(() => {
      });
    }, 2e4);
    return () => clearInterval(timer);
  }, [id, data?.orders.current_page, busy]);
  async function act(action, o, extra = {}) {
    if (busy) return;
    if (!admin && !pin.current?.value) {
      pin.current?.focus();
      return fail("Enter your wallet PIN for this action.");
    }
    if (admin && action !== "settle") {
      extra.reason = prompt("Resolution reason (5\u2013180 characters)");
      if (!extra.reason) return;
    }
    if (action === "paid") {
      extra.reference = prompt("Payment reference (6\u201364 letters, digits or hyphens)");
      if (!extra.reference) return;
    }
    const detail = o ? "AG-" + o.id + " \xB7 " + o.amount + " BAC \xB7 " + o.price + " " + o.currency : extra.side + " " + extra.amount + " BAC \xB7 " + extra.price + " " + data.currency;
    if (!confirm(detail + "\n" + (action === "release" ? "Confirm receipt in your own account before releasing BAC." : action === "reserve" ? "On acceptance the seller\u2019s BAC will be held. Continue?" : action + "?"))) return;
    lock(true);
    fail("");
    try {
      await api(admin, "/manual", { action, agent_id: id, order_id: o?.id, walletPin: pin.current?.value, ...extra });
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
  return /* @__PURE__ */ R.createElement("section", { ref: panel, className: "ad-stack ad-manual" }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, data.business, " \xB7 Manual BAC orders"), /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => load(data.orders.current_page) }, "Refresh")), data.stats && /* @__PURE__ */ R.createElement("div", { className: "agent-metrics" }, Object.entries(data.stats).map(([k, v]) => /* @__PURE__ */ R.createElement("div", { key: k }, k, /* @__PURE__ */ R.createElement("strong", null, v, " BAC")))), !admin && /* @__PURE__ */ R.createElement("label", null, "Wallet PIN \xB7 required for each transaction", /* @__PURE__ */ R.createElement("input", { ref: pin, className: "aa-input", type: "password", inputMode: "numeric", autoComplete: "off" })), data.enabled && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("small", null, data.methods ? data.methods + " \xB7 " : "", price ? "1 " + data.currency + " = " + data.rate + " BAC" : "Rate unavailable"), /* @__PURE__ */ R.createElement("form", { onSubmit: (e) => {
    e.preventDefault();
    requestId.current ??= crypto.randomUUID();
    act("reserve", null, { ...fields(e.currentTarget), price, request_id: requestId.current });
  }, onChange: () => requestId.current = null }, /* @__PURE__ */ R.createElement("label", null, "Direction", /* @__PURE__ */ R.createElement("select", { className: "aa-input", name: "side" }, /* @__PURE__ */ R.createElement("option", { value: "buy" }, "Buy BAC"), /* @__PURE__ */ R.createElement("option", { value: "sell" }, "Sell BAC"))), /* @__PURE__ */ R.createElement("label", null, "Amount in BAC", /* @__PURE__ */ R.createElement("input", { name: "amount", value: amount, onChange: (e) => update(e.target.value), className: "aa-input", type: "number", min: "1", max: "400000", required: true })), /* @__PURE__ */ R.createElement(Btn, { type: "submit", disabled: busy || !(price > 0) }, "Request \xB7 ", price, " ", data.currency))), error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), !data.orders.total && /* @__PURE__ */ R.createElement("small", null, "No manual orders yet."), data.orders.data.map((o) => {
    const action = (k, l) => /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => act(k, o) }, l);
    return /* @__PURE__ */ R.createElement("article", { className: "ad-stack ad-notice", key: o.id }, /* @__PURE__ */ R.createElement("div", { className: "agent-line" }, /* @__PURE__ */ R.createElement("strong", null, "AG-", o.id, " \xB7 ", admin ? "Customer " + o.side : o.seller ? "Sell" : "Buy", " \xB7 ", o.amount, " BAC"), /* @__PURE__ */ R.createElement("b", null, o.price, " ", o.currency)), /* @__PURE__ */ R.createElement("small", null, o.status, " ", ["requested", "reserved"].includes(o.status) && " \xB7 Deadline " + new Date(o.expires_at).toLocaleString(), " ", o.payment_ref && " \xB7 Ref " + o.payment_ref), /* @__PURE__ */ R.createElement("div", { className: "mc-unread", role: "status" }, o.unread > 0 ? o.unread + " unread \xB7 " : "", o.proofs > 0 ? o.proofs + " payment proof(s)" : ""), o.commission != null && /* @__PURE__ */ R.createElement("small", null, "Commission \xB7 ", o.commission, " BAC ", o.settled_at && " \xB7 Paid"), o.status === "reserved" && /* @__PURE__ */ R.createElement("small", null, "Seller BAC held. Confirm the receiving account in chat before paying. If payment was sent, never cancel. Open a dispute instead."), /* @__PURE__ */ R.createElement("div", { className: "ad-actions" }, agent && o.status === "requested" && action("accept", "Accept & hold BAC"), !admin && (o.status === "requested" || !o.seller && o.status === "reserved") && action("cancel", "Cancel unpaid"), !admin && !o.seller && o.status === "reserved" && action("paid", "I paid"), !admin && o.seller && o.status === "paid" && action("release", "Confirm receipt & release"), !admin && ["paid", "reserved"].includes(o.status) && action("dispute", "Open dispute"), admin && o.status === "disputed" && /* @__PURE__ */ R.createElement(R.Fragment, null, action("cancel", "Refund seller"), action("release", "Release to buyer")), admin && o.status === "completed" && !o.settled_at && o.commission > 0 && action("settle", "Pay commission"), /* @__PURE__ */ R.createElement(Btn, { "aria-expanded": chat === o.id, onClick: () => open(chat === o.id ? 0 : o.id) }, chat === o.id ? "Close chat" : "Order chat")), chat === o.id && /* @__PURE__ */ R.createElement(ManualThread, { key: o.id, admin, id, order: o, role }));
  }), /* @__PURE__ */ R.createElement(Pager, { list: data.orders, change: load }));
}
function ManualMarket({ a }) {
  const [data, set] = R.useState(), [id, choose] = R.useState(0), [error, fail] = R.useState("");
  R.useEffect(() => {
    api(false, "/manual").then(set).catch((e) => fail(e.message));
  }, []);
  return /* @__PURE__ */ R.createElement("details", { className: "agent-box" }, /* @__PURE__ */ R.createElement("summary", null, a ? "Agent dashboard \xB7 Manual BAC trading" : "Manual BAC trading"), /* @__PURE__ */ R.createElement("div", { className: "agent-content" }, error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), a && /* @__PURE__ */ R.createElement(Btn, { onClick: () => choose(a.id) }, "My agent desk"), data?.offers.map((x) => /* @__PURE__ */ R.createElement(Btn, { key: x.id, onClick: () => choose(x.id) }, x.business, " \xB7 ", x.language, " \xB7 ", x.methods)), data?.history.map((n) => /* @__PURE__ */ R.createElement(Btn, { key: n, onClick: () => choose(n) }, "Order history \xB7 Agent #", n)), data && !a && !data.offers.length && !data.history.length && /* @__PURE__ */ R.createElement("small", null, "No active agents for this country."), id > 0 && /* @__PURE__ */ R.createElement(ManualOrders, { key: id, id, role: a?.id === id ? "agent" : "customer" })));
}
function Marketplace({ bn }) {
  const [data, set] = R.useState(null), [id, choose] = R.useState(0), [error, fail] = R.useState("");
  const tr = (en, bd) => bn ? bd : en;
  const [loading, pending] = R.useState(true);
  const request2 = R.useRef(0);
  async function load(page = 1, lang = "") {
    const seq = ++request2.current;
    const params = new URLSearchParams({ page, language: lang.trim(), minimum: minimum.current.value, method: method.current.value.trim(), online: Number(online.current.checked) });
    pending(true);
    fail("");
    try {
      const result = await api(false, "/desk?" + params);
      if (seq === request2.current) set(result);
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
    load();
  }, []);
  return /* @__PURE__ */ R.createElement("div", { className: "ad-stack" }, id > 0 && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement(Btn, { onClick: () => choose(0) }, "\u2190 ", tr("All agents", "\u09B8\u09AC \u098F\u099C\u09C7\u09A8\u09CD\u099F")), /* @__PURE__ */ R.createElement(Desk, { customer: true, id, key: id, bn, refresh: () => load(data.agents.current_page, ref.current.value) })), /* @__PURE__ */ R.createElement("div", { className: "ad-stack", hidden: !!id, style: id ? { display: "none" } : {} }, /* @__PURE__ */ R.createElement("form", { className: "ad-filters market-search", onSubmit: (e) => {
    e.preventDefault();
    load(1, ref.current.value);
  } }, /* @__PURE__ */ R.createElement("label", null, tr("Language", "\u09AD\u09BE\u09B7\u09BE"), /* @__PURE__ */ R.createElement("input", { ref, className: "aa-input", placeholder: tr("English", "\u09AC\u09BE\u0982\u09B2\u09BE") })), /* @__PURE__ */ R.createElement("label", null, tr("Payment method", "\u09AA\u09C7\u09AE\u09C7\u09A8\u09CD\u099F \u09AE\u09BE\u09A7\u09CD\u09AF\u09AE"), /* @__PURE__ */ R.createElement("input", { ref: method, className: "aa-input", maxLength: "50" })), /* @__PURE__ */ R.createElement("label", null, tr("Min stock", "\u09A8\u09CD\u09AF\u09C2\u09A8\u09A4\u09AE \u09B8\u09CD\u099F\u0995"), /* @__PURE__ */ R.createElement("input", { type: "number", inputMode: "numeric", min: "0", className: "aa-input", ref: minimum, placeholder: "BAC" })), /* @__PURE__ */ R.createElement("label", null, /* @__PURE__ */ R.createElement("input", { ref: online, type: "checkbox" }), tr("Online only", "\u09B6\u09C1\u09A7\u09C1 \u0985\u09A8\u09B2\u09BE\u0987\u09A8")), /* @__PURE__ */ R.createElement("div", { className: "market-actions" }, /* @__PURE__ */ R.createElement("button", { className: "aa-btn aa-btn--primary", type: "submit", disabled: loading }, tr("Find agents", "\u0996\u09C1\u0981\u099C\u09C1\u09A8")), /* @__PURE__ */ R.createElement(Btn, { onClick: (e) => {
    e.currentTarget.form.reset();
    load();
  } }, tr("Clear", "\u09AE\u09C1\u099B\u09C1\u09A8")))), loading && /* @__PURE__ */ R.createElement("p", { role: "status" }, tr("Finding agents\u2026", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u0996\u09CB\u0981\u099C\u09BE \u09B9\u099A\u09CD\u099B\u09C7\u2026")), error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), !loading && data && /* @__PURE__ */ R.createElement(R.Fragment, null, /* @__PURE__ */ R.createElement("div", { className: "market-summary" }, /* @__PURE__ */ R.createElement("strong", null, tr("Agents", "\u098F\u099C\u09C7\u09A8\u09CD\u099F"), " \xB7 ", data.agents.total), /* @__PURE__ */ R.createElement("span", { className: "market-stock" }, tr("Test balance", "\u099F\u09C7\u09B8\u09CD\u099F \u09AC\u09CD\u09AF\u09BE\u09B2\u09C7\u09A8\u09CD\u09B8"), " ", /* @__PURE__ */ R.createElement("img", { src: "/assets/bac-coin.webp?v=13", width: "20", height: "20", alt: "BAC" }), data.balance)), !data.agents.total && /* @__PURE__ */ R.createElement("div", { className: "ad-notice market-empty", role: "status" }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: "market" }), /* @__PURE__ */ R.createElement("strong", null, tr("No matching agents in your region", "\u0986\u09AA\u09A8\u09BE\u09B0 \u0985\u099E\u09CD\u099A\u09B2\u09C7 \u0995\u09CB\u09A8\u09CB \u098F\u099C\u09C7\u09A8\u09CD\u099F \u09AE\u09C7\u09B2\u09C7\u09A8\u09BF")), /* @__PURE__ */ R.createElement("span", null, tr("Clear filters or check again later.", "\u09AB\u09BF\u09B2\u09CD\u099F\u09BE\u09B0 \u09AE\u09C1\u099B\u09C1\u09A8 \u0985\u09A5\u09AC\u09BE \u09AA\u09B0\u09C7 \u0986\u09AC\u09BE\u09B0 \u09A6\u09C7\u0996\u09C1\u09A8\u0964"))), /* @__PURE__ */ R.createElement("div", { className: "ad-cards" }, data.agents.data.map((x) => /* @__PURE__ */ R.createElement(MarketCard, { key: x.id, x, bn, onPick: () => choose(x.id) }))), /* @__PURE__ */ R.createElement(Pager, { list: data.agents, change: (p) => {
    choose(0);
    load(p, ref.current.value);
  } })), data?.previous?.map((x) => /* @__PURE__ */ R.createElement(Btn, { key: x.agent_id, onClick: () => choose(x.agent_id) }, tr("My orders \xB7 Agent", "\u0986\u09AE\u09BE\u09B0 \u0985\u09B0\u09CD\u09A1\u09BE\u09B0 \xB7 \u098F\u099C\u09C7\u09A8\u09CD\u099F"), " #", x.agent_id))));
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
  const a = d?.application;
  const closed = !!d && (!d.markets.length || !!d.country && !d.markets.some((m) => m.country === d.country));
  const input = (name, en, bd, props = {}) => /* @__PURE__ */ R.createElement("label", null, tr(en, bd), /* @__PURE__ */ R.createElement("input", { className: "aa-input", required: true, name, ...props }));
  return /* @__PURE__ */ R.createElement(R.Fragment, null, d?.sandbox && /* @__PURE__ */ R.createElement("div", { className: "agent-box ad-launch" }, (d.agent || a?.status === "sandbox") && /* @__PURE__ */ R.createElement("a", { href: agentLink("home") }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: "home" }), tr("Agent dashboard", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09A1\u09CD\u09AF\u09BE\u09B6\u09AC\u09CB\u09B0\u09CD\u09A1"), " \u2192"), /* @__PURE__ */ R.createElement("a", { href: agentLink("market") }, /* @__PURE__ */ R.createElement(NavGlyph, { tab: "market" }), tr("Agent marketplace", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09AE\u09BE\u09B0\u09CD\u0995\u09C7\u099F\u09AA\u09CD\u09B2\u09C7\u09B8"), " \u2192")), /* @__PURE__ */ R.createElement("details", { className: "agent-box", open, onToggle: (e) => {
    if (e.target === e.currentTarget) toggle(e.currentTarget.open);
  } }, /* @__PURE__ */ R.createElement("summary", null, expanded && a ? tr("Application & verification", "\u0986\u09AC\u09C7\u09A6\u09A8 \u0993 \u09AF\u09BE\u099A\u09BE\u0987") : a ? tr("Agent centre", "\u098F\u099C\u09C7\u09A8\u09CD\u099F \u09B8\u09C7\u09A8\u09CD\u099F\u09BE\u09B0") : tr("Become a BAC agent", "BAC \u098F\u099C\u09C7\u09A8\u09CD\u099F \u09B9\u09CB\u09A8"), /* @__PURE__ */ R.createElement("span", null, a?.status || tr("Apply now", "\u0986\u09AC\u09C7\u09A6\u09A8 \u0995\u09B0\u09C1\u09A8"))), /* @__PURE__ */ R.createElement("div", { className: "agent-content" }, error && /* @__PURE__ */ R.createElement("p", { role: "alert" }, error), a && /* @__PURE__ */ R.createElement("div", { className: "application-state" }, a.status === "sandbox" ? tr("Test access only. Identity documents are not needed in sandbox.", "\u09B6\u09C1\u09A7\u09C1 \u099F\u09C7\u09B8\u09CD\u099F \u0985\u09CD\u09AF\u09BE\u0995\u09CD\u09B8\u09C7\u09B8\u0964 \u09B8\u09CD\u09AF\u09BE\u09A8\u09CD\u09A1\u09AC\u0995\u09CD\u09B8\u09C7 \u09AA\u09B0\u09BF\u099A\u09DF\u09AA\u09A4\u09CD\u09B0 \u09AA\u09CD\u09B0\u09DF\u09CB\u099C\u09A8 \u09A8\u09C7\u0987\u0964") : a.status === "pending" ? tr("Application received. Check messages for updates.", "\u0986\u09AC\u09C7\u09A6\u09A8 \u099C\u09AE\u09BE \u09B9\u09DF\u09C7\u099B\u09C7\u0964 \u09AC\u09BE\u09B0\u09CD\u09A4\u09BE\u09DF \u0986\u09AA\u09A1\u09C7\u099F \u09A6\u09C7\u0996\u09C1\u09A8\u0964") : null), d && (!a || a.status === "rejected") && /* @__PURE__ */ R.createElement("form", { className: "ad-form agent-application", onSubmit: (e) => {
    e.preventDefault();
    if (closed || busy) return;
    const values = fields(e.currentTarget);
    for (const key2 of Object.keys(values)) values[key2] = values[key2].trim();
    if (!values.whatsapp && !values.telegram) {
      fail(tr("Add WhatsApp or Telegram.", "WhatsApp \u0985\u09A5\u09AC\u09BE Telegram \u09A6\u09BF\u09A8\u0964"));
      e.currentTarget.elements.whatsapp.focus();
      return;
    }
    load(values);
  } }, /* @__PURE__ */ R.createElement("strong", { className: "apply-heading" }, tr("Applicant details", "\u0986\u09AC\u09C7\u09A6\u09A8\u0995\u09BE\u09B0\u09C0\u09B0 \u09A4\u09A5\u09CD\u09AF")), input("name", "Full name", "\u09AA\u09C2\u09B0\u09CD\u09A3 \u09A8\u09BE\u09AE", { minLength: 2, maxLength: 80, autoComplete: "name" }), input("business", "Business (optional)", "\u09AA\u09CD\u09B0\u09A4\u09BF\u09B7\u09CD\u09A0\u09BE\u09A8 (\u0990\u099A\u09CD\u099B\u09BF\u0995)", { required: false, minLength: 3, maxLength: 100 }), /* @__PURE__ */ R.createElement("label", null, tr("Country", "\u09A6\u09C7\u09B6"), /* @__PURE__ */ R.createElement("select", { className: "aa-input", name: "country", required: true, value: country || d.country || "", onChange: (e) => pick(e.target.value) }, /* @__PURE__ */ R.createElement("option", { value: "" }, tr("Select market", "\u09A6\u09C7\u09B6 \u09AC\u09BE\u099B\u09C1\u09A8")), d.markets.filter((m) => !d.country || d.country === m.country).map((m) => /* @__PURE__ */ R.createElement("option", { key: m.country, value: m.country }, m.name, " \xB7 ", m.currency)))), closed && /* @__PURE__ */ R.createElement("p", { role: "status" }, tr("Applications are closed for this market.", "\u098F\u0987 \u09A6\u09C7\u09B6\u09C7 \u0986\u09AC\u09C7\u09A6\u09A8 \u09AC\u09A8\u09CD\u09A7 \u09B0\u09DF\u09C7\u099B\u09C7\u0964")), input("city", "City", "\u09B6\u09B9\u09B0", { maxLength: 70 }), input("language", "Preferred language", "\u09AD\u09BE\u09B7\u09BE", { maxLength: 40, list: "ad-languages" }), /* @__PURE__ */ R.createElement("datalist", { id: "ad-languages" }, d.markets.find((m) => m.country === (country || d.country))?.languages?.split(",").map((l) => /* @__PURE__ */ R.createElement("option", { key: l }, l))), input("volume", "Expected BAC / month", "\u09AE\u09BE\u09B8\u09BF\u0995 BAC", { type: "number", min: 1, max: 1e8 }), /* @__PURE__ */ R.createElement("p", null, tr("Provide WhatsApp or Telegram for review.", "\u09AF\u09CB\u0997\u09BE\u09AF\u09CB\u0997\u09C7\u09B0 \u099C\u09A8\u09CD\u09AF WhatsApp \u0985\u09A5\u09AC\u09BE Telegram \u09A6\u09BF\u09A8\u0964")), input("whatsapp", "WhatsApp (+country code)", "WhatsApp (+\u09A6\u09C7\u09B6\u09C7\u09B0 \u0995\u09CB\u09A1)", { required: false, type: "tel", pattern: "[+][1-9][0-9]{7,14}", placeholder: "+880\u2026", maxLength: 16 }), input("telegram", "Telegram", "Telegram", { required: false, pattern: "@?[a-zA-Z0-9_]{5,32}", placeholder: "@username", maxLength: 33 }), input("methods", "Payment methods only", "\u09AA\u09C7\u09AE\u09C7\u09A8\u09CD\u099F \u09AA\u09A6\u09CD\u09A7\u09A4\u09BF\u09B0 \u09A8\u09BE\u09AE", { maxLength: 150 }), input("experience", "Experience (optional)", "\u0985\u09AD\u09BF\u099C\u09CD\u099E\u09A4\u09BE (\u0990\u099A\u09CD\u099B\u09BF\u0995)", { required: false, maxLength: 500 }), /* @__PURE__ */ R.createElement("label", null, /* @__PURE__ */ R.createElement("input", { type: "checkbox", required: true, name: "consent", value: "1" }), tr("I agree to admin contact. Do not send ID documents or passwords.", "\u0985\u09CD\u09AF\u09BE\u09A1\u09AE\u09BF\u09A8\u09C7\u09B0 \u09AF\u09CB\u0997\u09BE\u09AF\u09CB\u0997\u09C7 \u09B8\u09AE\u09CD\u09AE\u09A4\u0964 \u09AA\u09B0\u09BF\u099A\u09DF\u09AA\u09A4\u09CD\u09B0 \u09AC\u09BE \u09AA\u09BE\u09B8\u0993\u09DF\u09BE\u09B0\u09CD\u09A1 \u09AA\u09BE\u09A0\u09BE\u09AC\u09C7\u09A8 \u09A8\u09BE\u0964")), /* @__PURE__ */ R.createElement(Btn, { type: "submit", disabled: busy || closed }, tr("Submit application", "\u0986\u09AC\u09C7\u09A6\u09A8 \u09AA\u09BE\u09A0\u09BE\u09A8"))), /* @__PURE__ */ R.createElement(Btn, { disabled: busy, onClick: () => load() }, tr("Refresh status", "\u0985\u09AC\u09B8\u09CD\u09A5\u09BE \u09A6\u09C7\u0996\u09C1\u09A8")), open && a && /* @__PURE__ */ R.createElement(Desk, { id: a.id, bn, tab: "account", applicationStatus: a.status }))), d?.manual && /* @__PURE__ */ R.createElement(ManualMarket, { a: d.agent }), d?.agent && /* @__PURE__ */ R.createElement(Sales, { bn }));
}
export {
  AgentPanel,
  AgentPortal
};
