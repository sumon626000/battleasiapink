import {AgentPortal} from "./agents.js?v=43";
import {
  useBacSummary,
  BacWalletOverview,
  BacRecentActivity,
  ShopStats,
  packArt,
  shopIcon,
} from "./shop-overview.js";
import { l as useShell, d as useShopParams } from "./router-Dk8Vd9mm.js";
const element = (...args) => _.createElement(...args);
const cost = (pack) => Number(pack.quote?.payAmount ?? pack.price);
const saving = (pack) =>
  Math.max(0, Number(pack.quote?.listAmount ?? 0) - cost(pack));
function valueOfPack(pack) {
  const qty = Number(pack.amount) + Number(pack.bonusBac || 0);
  return !pack.quote || pack.remainingForMe === 0 || qty <= 0 || cost(pack) <= 0
    ? Infinity
    : cost(pack) / qty;
}

const __vite__mapDeps = (
  i,
  m = __vite__mapDeps,
  d = m.f ||
    (m.f = [
      "assets/BuyCelebration-8uADpXkW.js",
      "assets/rolldown-runtime-hePW80VL.js",
      "assets/react-BXM82Vr3.js",
      "assets/BuyCelebration-CoGOsDxw.css",
    ]),
) => i.map((i) => d[i]);
import { r as e } from "./rolldown-runtime-hePW80VL.js";
import { i as t, t as n } from "./react-BXM82Vr3.js";
import { f as r, n as i } from "./router-Dk8Vd9mm.js";
import {
  M as a,
  S as o,
  d as s,
  f as c,
  o as l,
  s as u,
  u as ee,
} from "./index-BmIxVlxY.js";
import { t as te } from "./EmTitle-D_4AIFVe.js";
import {
  a as d,
  d as f,
  l as p,
  n as ne,
  o as re,
  t as m,
} from "./m06-BEBj5ctN.js";
import { n as h } from "./motion-BDZFyKki.js";
import { d as ie, i as g, t as ae } from "./wallet-BH3yT_G2.js";
var _ = e(t(), 1),
  v = n(),
  y = {
    bkash: `/assets/pay/bkash.png`,
    nagad: `/assets/pay/nagad.png`,
    crypto: `/assets/pay/usdt.png`,
  };
function b(e) {
  let t = (e ?? ``).toLowerCase();
  return t.includes(`bkash`) || t.includes(`b-kash`)
    ? `bkash`
    : t.includes(`nagad`)
      ? `nagad`
      : t.includes(`crypto`) || t.includes(`usdt`) || t.includes(`tether`)
        ? `crypto`
        : null;
}
function oe({ kind: e }) {
  return (0, v.jsx)(`span`, {
    className: `pay-brand pay-brand--${e}`,
    children: (0, v.jsx)(`img`, {
      src: y[e],
      alt: ``,
      width: 64,
      height: 64,
      draggable: !1,
    }),
  });
}
function se({ currencies: e, defaultCode: t, onBuy: n }) {
  let { t: r } = ee(),
    [o, s] = (0, _.useState)(t || e[0]?.code || `BDT`),
    [c, l] = (0, _.useState)(`pay`),
    [u, te] = (0, _.useState)(`1000`),
    [d, f] = (0, _.useState)(null),
    [re, ie] = (0, _.useState)(!1),
    [g, ae] = (0, _.useState)(``),
    y = e.find((e) => e.code === o);
  ((0, _.useEffect)(() => {
    t && e.some((e) => e.code === t) && s(t);
  }, [t, e]),
    (0, _.useEffect)(() => {
      let e = Number(u);
      if (!u.trim() || !Number.isFinite(e) || e <= 0) {
        ie(false);
        ae("");
        f(null);
        return;
      }
      ie(true);
      let t = new AbortController(),
        n = window.setTimeout(() => {
          (ae(``),
            ne(
              c === `pay`
                ? { currency: o, amount: e }
                : { currency: o, bac: e },
              t.signal,
            )
              .then(quote => {if (!t.signal.aborted) f(quote)})
              .catch((e) => {
                t.signal.aborted ||
                  (f(null), ae(a(e) ? e.message : r(`m06.calc.fail`)));
              })
              .finally(() => !t.signal.aborted && ie(!1)));
        }, 300);
      return () => {
        (t.abort(), window.clearTimeout(n));
      };
    }, [o, c, u, r]));
  let b = y?.decimals ?? 2;
  return (0, v.jsxs)(`section`, {
    className: `aa-card m06-calc`,
    "aria-label": r(`m06.calc.title`),
    children: [
      (0, v.jsxs)(`div`, {
        className: `aa-card-head`,
        children: [
          (0, v.jsx)(`h2`, {
            className: `aa-card-title`,
            children: r(`m06.calc.title`),
          }),
          (0, v.jsx)(`span`, {
            className: `aa-badge aa-badge--muted`,
            children: r(`m06.calc.live`),
          }),
        ],
      }),
      (0, v.jsxs)(`div`, {
        className: `m06-calc-grid`,
        children: [
          (0, v.jsxs)(`label`, {
            className: `aa-field`,
            children: [
              (0, v.jsx)(`span`, {
                className: `aa-label`,
                children: r(`m06.calc.currency`),
              }),
              (0, v.jsx)(`select`, {
                className: `aa-select`,
                value: o,
                onChange: (e) => s(e.target.value),
                "aria-label": r(`m06.calc.currency`),
                children: e.map((e) =>
                  (0, v.jsxs)(
                    `option`,
                    {
                      value: e.code,
                      children: [e.symbol, ` `, e.code, ` · `, e.name],
                    },
                    e.code,
                  ),
                ),
              }),
            ],
          }),
          (0, v.jsxs)(`div`, {
            className: `aa-field`,
            children: [
              (0, v.jsx)(`span`, {
                className: `aa-label`,
                children: r(`m06.calc.mode`),
              }),
              (0, v.jsxs)(`div`, {
                className: `aa-pills`,
                role: `group`,
                children: [
                  (0, v.jsxs)(`button`, {
                    type: `button`,
                    className: `aa-pill${c === `pay` ? ` is-active` : ``}`,
                    "aria-pressed": c === `pay`,
                    onClick: () => l(`pay`),
                    children: [r(`m06.calc.iPay`), ` `, o],
                  }),
                  (0, v.jsxs)(`button`, {
                    type: `button`,
                    className: `aa-pill${c === `get` ? ` is-active` : ``}`,
                    "aria-pressed": c === `get`,
                    onClick: () => l(`get`),
                    children: [r(`m06.calc.iGet`), ` BAC`],
                  }),
                ],
              }),
            ],
          }),
          (0, v.jsxs)(`label`, {
            className: `aa-field m06-calc-amt`,
            children: [
              (0, v.jsx)(`span`, {
                className: `aa-label`,
                children:
                  c === `pay`
                    ? `${r(`m06.calc.amountIn`)} ${o}`
                    : r(`m06.calc.amountBac`),
              }),
              (0, v.jsx)(`input`, {
                className: `aa-input`,
                inputMode: `decimal`,
                type: `number`,
                min: 0,
                step: `any`,
                value: u,
                onChange: (e) => te(e.target.value),
              }),
            ],
          }),
        ],
      }),
      element(
        "div",
        { className: "quick-values", role:"group", "aria-label":r("m06.calc.title") },
        [100, 500, 1000, 5000].map((num) =>
          element(
            "button",
            {
              key: num,
              type: "button",
              "aria-pressed": Number(u) === num,
              onClick: () => te(String(num)),
            },
            num.toLocaleString(),
          ),
        ),
      ),
      (0, v.jsx)("div", {
        className: `m06-calc-out${re ? ` is-busy` : ``}`,
        "aria-live": `polite`,
        "aria-busy": re,
        children: re ? element("p",{className:"calc-updating"},document.documentElement.lang.startsWith("bn")?"হিসাব হচ্ছে…":"Calculating…") : d
          ? (0, v.jsxs)(v.Fragment, {
              children: [
                (0, v.jsxs)(`div`, {
                  className: `aa-tile`,
                  children: [
                    (0, v.jsx)(`span`, {
                      className: `aa-tile-lbl`,
                      children: r(`m06.calc.youPay`),
                    }),
                    (0, v.jsx)(`span`, {
                      className: `aa-tile-val`,
                      children: p(d.payAmount, d.currency, b),
                    }),
                  ],
                }),
                (0, v.jsxs)(`div`, {
                  className: `aa-tile aa-tile--violet`,
                  children: [
                    (0, v.jsx)(`span`, {
                      className: `aa-tile-lbl`,
                      children: r(`m06.calc.youGet`),
                    }),
                    (0, v.jsxs)(`span`, {
                      className: `aa-tile-val`,
                      children: [
                        (0, v.jsx)(h, { value: d.grossBac, format: m }),
                        ` BAC`,
                      ],
                    }),
                  ],
                }),
                (0, v.jsxs)(`p`, {
                  className: `aa-help m06-calc-rate`,
                  children: [
                    d.rate
                      ? `1 ${d.currency} = ${m(d.rate.bacPerUnit)} BAC`
                      : r(`m06.calc.noRate`),
                    ` · `,
                    r(`m06.calc.feeNote`), document.documentElement.lang.startsWith("bn")?" · প্যাকের ছাড় প্রযোজ্য নয়":" · Excludes pack discounts",
                  ],
                }),
                n && !re && d.grossBac > 0
                  ? (0, v.jsx)(`button`, {
                      className: `aa-btn aa-btn--primary aa-btn--sm`,
                      type: `button`,
                      onClick: () => n(d.grossBac),
                      children: r(`m06.calc.buyThis`),
                    })
                  : null,
              ],
            })
          : g
            ? (0, v.jsx)(`p`, { className: `aa-error`, children: g })
            : (0, v.jsx)(`p`, {
                className: `aa-help`,
                children: r(`m06.calc.enter`),
              }),
      }),

    ],
  });
}
var ce = (0, _.lazy)(() =>
  r(
    () => import(`./BuyCelebration-8uADpXkW.js`),
    __vite__mapDeps([0, 1, 2, 3]),
  ),
);
function le(e, t) {
  let n = l(e);
  return !n || n.includes(`currency.webp`) || /bac-coin/i.test(n)
    ? ``
    : t
      ? `${n}${n.includes(`?`) ? `&` : `?`}v=${t}`
      : n;
}
function ue(e, t) {
  return e
    ? e >= 120
      ? `~${Math.round(e / 60)} ${t(`m06.q.hours`)}`
      : `~${e} ${t(`m06.q.min`)}`
    : ``;
}
function de() {
  const [wideShop, setWideShop] = _.useState(() => window.matchMedia("(min-width: 900px)").matches);
  _.useEffect(() => {
    const query = window.matchMedia("(min-width: 900px)");
    const sync = () => setWideShop(query.matches);
    query.addEventListener("change", sync);
    sync();
    return () => query.removeEventListener("change", sync);
  }, []);
  const [agentCode,setAgentCode]=_.useState('');
  let { t: e } = ee(),
    shell = useShell(),
    bn = /[\u0980-\u09ff]/.test(e("shop.title")),
    txt = (en, bd) => (bn ? bd : en),
    [history, record] = _.useState(null),
    [sale, discounted] = _.useState(false),
    [sort, order] = _.useState(""),
    [advanced, expand] = _.useState(false),
    { toast: t, register: n } = c(),
    r = o(),
    [y, de] = (0, _.useState)(null),
    [x, fe] = (0, _.useState)(null),
    [S, pe] = (0, _.useState)([]),
    [C, me] = (0, _.useState)([]),
    [he, ge] = (0, _.useState)(0),
    [_e, ve] = (0, _.useState)(!1),
    [ye, w] = (0, _.useState)(``),
    [T, be] = (0, _.useState)(null),
    [xe, E] = (0, _.useState)(``),
    [Se, Ce] = (0, _.useState)(``),
    [we, Te] = (0, _.useState)(``),
    [D, Ee] = (0, _.useState)(!1),
    [De, O] = (0, _.useState)(() => crypto.randomUUID()),
    [Oe, ke] = (0, _.useState)(``),
    [k, A] = (0, _.useState)(`BDT`),
    [j, Ae] = (0, _.useState)(!1),
    [M, N] = (0, _.useState)(!1),
    [P, F] = (0, _.useState)(0),
    [je, Me] = (0, _.useState)(0),
    [I, Ne] = (0, _.useState)(``),
    [L, Pe] = (0, _.useState)(``),
    [R, Fe] = (0, _.useState)(``),
    [Ie, z] = (0, _.useState)(``),
    [B, V] = (0, _.useState)(null),
    [Le, H] = (0, _.useState)(``),
    [Re, ze] = (0, _.useState)(!1),
    [Be, Ve] = (0, _.useState)(0),
    [He, Ue] = (0, _.useState)(() => Number(r?.balance) || 0),
    walletSummary = useBacSummary(shell?.balance ?? He),
    [U, W] = (0, _.useState)(null),
    [We, Ge] = (0, _.useState)(!1),
    G = (0, _.useMemo)(() => y?.channels.deposit || [], [y]),
    K = (0, _.useMemo)(() => y?.currencies || [], [y]);
  (0, _.useEffect)(() => {
    function e(e) {
      let t = Number(e.detail);
      Number.isFinite(t) && Ue(t);
    }
    return (
      window.addEventListener(`ba-balance`, e),
      () => window.removeEventListener(`ba-balance`, e)
    );
  }, []);
  let q = (0, _.useCallback)(async () => {
    try {
      let e = await re(k);
      (fe(e), Ve(Date.now()));
    } catch (t) {
      ke(a(t) ? t.message : e(`errors.shopOffline`));
    }
  }, [e, k]);
  ((0, _.useEffect)(
    () =>
      n({
        quickJoin: () => t(e(`wallet.openPlay`)),
        copyRoom: () => t(e(`play.roomSoon`)),
        ready: () => t(e(`play.joinLobby`)),
        leave: () => t(e(`play.notInMatch`)),
        matchDetails: () => t(e(`play.openMatch`)),
        openChat: () => t(e(`play.joinChat`)),
        share: async () => {
          (await navigator.clipboard.writeText(window.location.href),
            t(e(`play.copied`)));
        },
        leaderboard: () => t(e(`play.results`)),
      }),
    [n, e, t],
  ),
    (0, _.useEffect)(() => {
      let t = !0;
      return (
        Promise.all([d(), g()])
          .then(([e, n]) => {
            if (!t) return;
            (de(e),
              record(n),
              pe(n.filter((e) => String(e.status) === `pending`)),
              me(n.filter((e) => String(e.status) === `rejected`)));
            let r =
              e.channels.deposit.find((e) => e.destination?.address) ||
              e.channels.deposit[0];
            E(r?.id || ``);
            let i = String(e.settings.base_currency || `BDT`);
            e.currencies.some((e) => e.code === i) && A(i);
          })
          .catch((n) => {
            t && (fe([]), ke(a(n) ? n.message : e(`errors.shopOffline`)));
          }),
        () => {
          t = !1;
        }
      );
    }, [e]),
    (0, _.useEffect)(() => {
      q();
    }, [q]),
    (0, _.useEffect)(() => {
      let e = () => {
        document.visibilityState === `visible` && q();
      };
      return (
        document.addEventListener(`visibilitychange`, e),
        () => document.removeEventListener(`visibilitychange`, e)
      );
    }, [q]));
  let J = (0, _.useMemo)(() => G.find((e) => e.id === xe) || null, [xe, G]),
    Y = J?.destination || null,
    Ke = J ? b(J.channel_name) : null,
    qe = J?.currency || k,
    X = J?.kind === `crypto` || Ke === `crypto`,
    Z = X && P > 0 && je <= 0;
  const [attempt, retryQuote] = _.useState(0);
  const canPay = !!String(Y?.address ?? "").trim();
  _.useEffect(() => {
    if (!j) return;
    const previous = document.activeElement;

    return () => previous?.focus?.({preventScroll:true});
  }, [j]);
  _.useLayoutEffect(()=>{
    if(!j)return;
    const title=document.getElementById("sec-pay-title");
    title?.closest(".sp-dlg")?.scrollTo(0,0);
    title?.focus({preventScroll:true});
  },[j,M]);
  ((0, _.useLayoutEffect)(() => {
    W(null);
    w("");
    Ge(false);
    if (!j || !T || !J || !canPay) return;
    Ge(true);
    const controller = new AbortController();
    const {signal} = controller;
    const timer = window.setTimeout(async () => {
      try {
        const quote = await ne({
          currency: qe, channel: J.id,
          ...(T.pkg ? { packageId: T.pkg.id } : { bac: T.bac }),
          ...(B ? { coupon: B.code } : {}),
        }, signal);
        if (!signal.aborted) W(quote);
      } catch (err) {
        if (!signal.aborted) w(a(err) ? err.message : e("m06.calc.fail"));
      } finally {
        if (!signal.aborted) Ge(false);
      }
    }, 200);
    return () => {controller.abort(); window.clearTimeout(timer)};
  }, [j, T, qe, J?.id, Y?.address, B, attempt]),
    (0, _.useEffect)(() => {
      if (!M || !X || !P) return;
      let e = () => Me(Math.max(0, P - Date.now()));
      e();
      let t = window.setInterval(e, 1e3);
      return () => window.clearInterval(t);
    }, [M, X, P]));
  async function Je(n) {
    if ((n.preventDefault(), !D)) {
      if (!T || !U || We || !canPay) {
        t(e(`shop.pickPack`));
        return;
      }
      if (!J || !Y) {
        t(e(`shop.pickChannel`));
        return;
      }
      if (!U.ok) {
        w(Object.values(U.errors)[0] || e(`shop.depositFail`));
        return;
      }
      if (!Se.trim()) {
        w(e(`shop.trxRequired`));
        return;
      }
      if (Z || (X && P && Date.now() >= P)) {
        w(e(`shop.cryptoExpired`));
        return;
      }
      if (!navigator.onLine) {
        w(e(`net.offline`));
        return;
      }
      (w(``), Ee(!0));
      try {
        (await ie(
          {
            ...(T.pkg ? { shop_item_id: T.pkg.id } : {}),
            ...(T.pkg && agentCode.trim() ? {agent_code:agentCode.trim().toUpperCase()} : {}),
            coin_amount: U.grossBac,
            payment_amount: U.payTotal ?? 0,
            payment_channel: J.id,
            transaction_id: Se.trim(),
            to_wallet_address: Y.address,
            from_address: we.trim(),
            payment_currency: U.currency,
            user_email: r?.email || ``,
            username: r?.username || ``,
            ...(B ? { coupon_code: B.code } : {}),
          },
          De,
        ),
          t(e(`shop.depositOk`)),
          ge(U.creditBac),
          ve(!0),
          Ce(``),
          Te(``),
          N(!1),
          Ae(!1),
          O(crypto.randomUUID()));
        let n = await g();
        (record(n),
          pe(n.filter((e) => String(e.status) === `pending`)),
          me(n.filter((e) => String(e.status) === `rejected`)),
          q());
      } catch (n) {
        let r =
          a(n) && n.status === 409
            ? e(`shop.already`)
            : a(n)
              ? n.message
              : e(`shop.depositFail`);
        (t(r),
          w(r),
          a(n) &&
            n.status >= 400 &&
            n.status < 500 &&
            n.status !== 409 &&
            O(crypto.randomUUID()));
      } finally {
        Ee(!1);
      }
    }
  }
  function Ye(e) {
    setAgentCode("");
    Ce(""); Te("");
    (be(e),
      N(!1),
      w(``),
      V(null),
      z(``),
      H(``),
      W(null),
      O(crypto.randomUUID()),
      I && E(I),
      Ae(!0));
  }
  async function Xe() {
    if (!T) return;
    let t = Ie.trim();
    if (!t) {
      H(e(`shop.couponNeed`));
      return;
    }
    (ze(!0), H(``));
    try {
      let e = await ae(t, U?.grossBac || T.pkg?.amount || T.bac);
      (V({ code: e.code, label: e.label }), z(e.code));
    } catch (t) {
      (V(null), H(a(t) ? t.message : e(`shop.couponFail`)));
    } finally {
      ze(!1);
    }
  }
  function Ze() {
    discounted(false);
    order("");
    (Ne(``), Pe(``), Fe(``));
  }
  let Qe = (0, _.useMemo)(() => {
    let e = x || [],
      t = Number(L),
      n = Number(R),
      r = G.find((e) => e.id === I),
      i = r?.channel_name?.toLowerCase() || ``,
      a = r ? b(r.channel_name) : null;
    return e
      .filter((e) => {
        if (sale && !saving(e)) return false;
        if (
          I &&
          e.paymentOptions?.length &&
          !e.paymentOptions.some((e) => {
            let t = e.toLowerCase();
            return t === i || (a != null && t.includes(a));
          })
        )
          return !1;
        let r = e.quote?.payAmount ?? e.price;
        return !(
          (L.trim() && Number.isFinite(t) && r < t) ||
          (R.trim() && Number.isFinite(n) && r > n)
        );
      })
      .sort((a, b) =>
        sort === "low"
          ? cost(a) - cost(b)
          : sort === "high"
            ? cost(b) - cost(a)
            : 0,
      );
  }, [x, I, L, R, G, sale, sort]);
  const priced = (x || [])
    .filter((p) => Number.isFinite(valueOfPack(p)) && p.quote.currency === k)
    .sort((a, b) => valueOfPack(a) - valueOfPack(b));
  const best =
    priced.length > 1 && valueOfPack(priced[0]) < valueOfPack(priced[1])
      ? priced[0]
      : null;
  function Q() {
    D || (Ae(!1), N(!1), F(0));
  }
  (0, _.useEffect)(() => {
    if (!j) return;
    function e(e) {
      if(e.key==="Tab"){
        const box=document.querySelector(".sp-dlg")
        if(!box)return
        const items=[...box.querySelectorAll("button:enabled,input:enabled,select:enabled,a[href],textarea:enabled,summary")].filter(x=>x.getClientRects().length&&x.tabIndex>=0)
        if(items.length&&(!box.contains(document.activeElement)||document.activeElement===(e.shiftKey?items[0]:items.at(-1))||(e.shiftKey&&document.activeElement.id==="sec-pay-title"))){
          e.preventDefault()
          items[e.shiftKey?items.length-1:0].focus()
        }
      }
      e.key === "Escape" && Q();
    }
    return (
      window.addEventListener(`keydown`, e),
      () => window.removeEventListener(`keydown`, e)
    );
  });
  let $e = K.find((e) => e.code === k),
    et = y ? y.settings.deposit_allow_custom_amount !== !1 : !1,
    tt = U ? Object.values(U.errors) : [],
    $ = U ? p(U.payTotal, U.currency, U.currencyDecimals) : `…`;
  async function nt(n) {
    try {
      (await navigator.clipboard.writeText(n), t(e(`shop.addrCopied`)));
    } catch {
      t(n);
    }
  }
  return (0, v.jsxs)(`main`, {
    className: `aa-page aa-page--wide sp-page`,
    children: [
      _e
        ? (0, v.jsx)(_.Suspense, {
            fallback: null,
            children: (0, v.jsx)(ce, { onDone: () => ve(!1) }),
          })
        : null,
      (0, v.jsxs)(`header`, {
        className: `aa-head aa-rise`,
        children: [
          (0, v.jsxs)(`div`, {
            children: [
              (0, v.jsxs)(`p`, {
                className: `aa-eyebrow`,
                children: [(0, v.jsx)(f, { name: `bag` }), e(`nav.shop`)],
              }),
              (0, v.jsx)(`h1`, {
                className: `aa-h1`,
                children: (0, v.jsx)(te, { text: e(`shop.title`) }),
              }),
              (0, v.jsx)(`p`, {
                className: `aa-lead`,
                children: txt(
                  "Choose a coin pack or calculate a custom amount.",
                  "কয়েন প্যাক বাছুন অথবা নিজের পছন্দের পরিমাণ হিসাব করুন।",
                ),
              }),
            ],
          }),
        ],
      }),
      element("div", { className: "shop-wallet-row" },
      element(BacWalletOverview, {
        summary: walletSummary.data,
        balance: shell?.balance ?? He,
        hidden: shell?.balanceHidden,
        toggleBalance: shell?.toggleBalance,
        bn,
      }),
      wideShop && element(BacRecentActivity, { state: walletSummary }),
      ),


      (0, v.jsxs)(`div`, {
        className: `aa-stack sp-alerts`,
        children: [
          S.length
            ? (0, v.jsxs)(`div`, {
                className: `aa-alert aa-alert--warn`,
                role: `status`,
                children: [
                  (0, v.jsx)(`span`, {
                    className: `aa-alert-ico`,
                    children: (0, v.jsx)(f, { name: `clock` }),
                  }),
                  (0, v.jsxs)(`div`, {
                    className: `aa-alert-body`,
                    children: [
                      (0, v.jsx)(`strong`, {
                        children: e(`shop.pendingTitle`),
                      }),
                      (0, v.jsxs)(`p`, {
                        children: [
                          S.length,
                          ` `,
                          S.length === 1
                            ? e(`shop.pendingOne`)
                            : e(`shop.pending`),
                          ` ·`,
                          ` `,
                          (0, v.jsx)(i, {
                            to: `/user/wallet?tab=history`,
                            children: e(`shop.viewHist`),
                          }),
                        ],
                      }),
                    ],
                  }),
                ],
              })
            : null,
          C[0]
            ? (0, v.jsxs)(`div`, {
                className: `aa-alert aa-alert--danger`,
                role: `alert`,
                children: [
                  (0, v.jsx)(`span`, {
                    className: `aa-alert-ico`,
                    children: (0, v.jsx)(f, { name: `x` }),
                  }),
                  (0, v.jsxs)(`div`, {
                    className: `aa-alert-body`,
                    children: [
                      (0, v.jsx)(`strong`, {
                        children: e(`shop.rejectedTitle`),
                      }),
                      (0, v.jsx)(`p`, {
                        children: String(
                          C[0].rejectionReason ||
                            C[0].rejection_reason ||
                            C[0].reason ||
                            e(`shop.resubmit`),
                        ),
                      }),
                    ],
                  }),
                ],
              })
            : null,
          he
            ? (0, v.jsxs)(`div`, {
                className: `aa-alert aa-alert--ok`,
                role: `status`,
                children: [
                  (0, v.jsx)(`span`, {
                    className: `aa-alert-ico`,
                    children: (0, v.jsx)(f, { name: `check` }),
                  }),
                  (0, v.jsxs)(`div`, {
                    className: `aa-alert-body`,
                    children: [
                      (0, v.jsx)(`strong`, { children: e(`shop.done`) }),
                      (0, v.jsxs)(`p`, {
                        children: [
                          (0, v.jsx)(u, { value: he }),
                          ` · `,
                          (0, v.jsx)(i, {
                            to: `/user/wallet?tab=history`,
                            children: e(`shop.viewHist`),
                          }),
                        ],
                      }),
                    ],
                  }),
                ],
              })
            : null,
          Oe
            ? (0, v.jsxs)(`div`, {
                className: `aa-alert aa-alert--danger`,
                role: `alert`,
                children: [
                  (0, v.jsx)(`span`, {
                    className: `aa-alert-ico`,
                    children: (0, v.jsx)(f, { name: `x` }),
                  }),
                  (0, v.jsx)(`div`, {
                    className: `aa-alert-body`,
                    children: (0, v.jsx)(`p`, { children: Oe }),
                  }),
                ],
              })
            : null,
        ],
      }),
      (0, v.jsxs)(`section`, {
        id: `bac-packages`,
        className: `aa-section sp-catalog`,
        children: [
          element(ShopStats, { orders: history, packs: x, bn }),
      y
        ? element(
            "section",
            { id:"payment-status", className: G.length ? "accepted-pay" : "accepted-pay pay-paused", role: "status" },
            element("strong", null, G.length ? txt("Payment methods", "পেমেন্ট মাধ্যম") : txt("Deposits paused", "ডিপোজিট বন্ধ")),
            G.length
              ? G.map((channel) =>
                  element(
                    "span",
                    { key: channel.id },
                    b(channel.channel_name)
                      ? element(oe, { kind: b(channel.channel_name) })
                      : null,
                    channel.channel_name,
                  ),
                )
              : element(
                  "span",
                  null,
                  txt(
                    "No payment method is active for your account. Prices are for reference.",
                    "এখন কোনো ডিপোজিট মাধ্যম চালু নেই।",
                  ),
                ),
          )
        : null,
          (0, v.jsxs)(`div`, {
            className: `aa-card aa-card--tight sp-toolbar`,
            "aria-label": e(`shop.filterPayment`),
            children: [
              element(
                "div",
                { className: "pack-tabs" },
                [false, true].map((flag) =>
                  element(
                    "button",
                    {
                      key: String(flag),
                      type: "button",
                      "aria-pressed": sale === flag,
                      onClick: () => discounted(flag),
                    },
                    flag
                      ? txt("Discounted", "ছাড়")
                      : txt("All packs", "সব প্যাক"),
                  ),
                ),
              ),
              element(
                "select",
                {
                  className: "aa-select pack-sort",
                  "aria-label": txt("Sort by price", "দাম অনুযায়ী সাজান"),
                  value: sort,
                  onChange: (event) => order(event.target.value),
                },
                element("option", { value: "" }, txt("Price", "দাম")),
                element(
                  "option",
                  { value: "low" },
                  txt("Low to high", "কম থেকে বেশি"),
                ),
                element(
                  "option",
                  { value: "high" },
                  txt("High to low", "বেশি থেকে কম"),
                ),
              ),
              K.length
                ? (0, v.jsx)(`label`, {
                    className: `m06-inline`,
                    children: (0, v.jsx)(`select`, {
                      className: `aa-select`,
                      "aria-label": e(`shop.selectCurrency`),
                      value: k,
                      onChange: (e) => A(e.target.value),
                      children: K.map((e) =>
                        (0, v.jsx)(
                          `option`,
                          { value: e.code, children: e.code },
                          e.code,
                        ),
                      ),
                    }),
                  })
                : null,
              element(
                "button",
                {
                  className: "shop-toggle",
                  type: "button",
                  "aria-expanded": advanced,
                  onClick: () => expand(!advanced),
                },
                txt("Filters", "ফিল্টার"),
                I || L || R ? " •" : "",
                shopIcon("chevron"),
              ),
              advanced &&
                G.length > 0 &&
                (0, v.jsxs)("div", {
                  className: "sp-paypills",
                  role: `group`,
                  "aria-label": e(`shop.filterPayment`),
                  children: [
                    (0, v.jsx)(`span`, {
                      className: `aa-kicker`,
                      children: e(`shop.filterPayment`),
                    }),
                    (0, v.jsxs)(`div`, {
                      className: `aa-pills`,
                      children: [
                        (0, v.jsx)(`button`, {
                          type: `button`,
                          className: `aa-pill${I ? `` : ` is-active`}`,
                          onClick: () => Ne(``),
                          children: e(`wallet.filtAll`),
                        }),
                        G.map((e) => {
                          let t = b(e.channel_name);
                          return (0, v.jsxs)(
                            `button`,
                            {
                              type: `button`,
                              className: `aa-pill${I === e.id ? ` is-active` : ``}`,
                              "aria-pressed": I === e.id,
                              onClick: () => {
                                (Ne(e.id),
                                  E(e.id),
                                  e.currency && A(e.currency));
                              },
                              children: [
                                t ? (0, v.jsx)(oe, { kind: t }) : null,
                                e.channel_name,
                              ],
                            },
                            e.id,
                          );
                        }),
                      ],
                    }),
                  ],
                }),
              advanced &&
                (0, v.jsxs)(`div`, {
                  className: `sp-range`,
                  role: `group`,
                  "aria-label": e(`shop.filterAmount`),
                  children: [
                    (0, v.jsxs)(`span`, {
                      className: `aa-kicker`,
                      children: [e(`shop.filterAmount`), ` (`, k, `)`],
                    }),
                    (0, v.jsx)(`input`, {
                      className: `aa-input`,
                      "aria-label": e(`shop.min`),
                      placeholder: e(`shop.min`),
                      inputMode: `decimal`,
                      value: L,
                      onChange: (e) => Pe(e.target.value),
                    }),
                    (0, v.jsx)(`span`, {
                      className: `sp-range-dash`,
                      "aria-hidden": !0,
                      children: `–`,
                    }),
                    (0, v.jsx)(`input`, {
                      className: `aa-input`,
                      "aria-label": e(`shop.max`),
                      placeholder: e(`shop.max`),
                      inputMode: `decimal`,
                      value: R,
                      onChange: (e) => Fe(e.target.value),
                    }),
                    (0, v.jsx)(`button`, {
                      className: `aa-btn aa-btn--ghost aa-btn--sm`,
                      type: `button`,
                      onClick: Ze,
                      children: e(`shop.clear`),
                    }),
                  ],
                }),
            ],
          }),
          x === null
            ? (0, v.jsx)(`div`, {
                className: `sp-grid`,
                children: Array.from({ length: 4 }).map((e, t) =>
                  (0, v.jsx)(`div`, { className: `aa-skel sp-pack-skel` }, t),
                ),
              })
            : x.length === 0
              ? (0, v.jsxs)(`div`, {
                  className: `aa-empty`,
                  children: [
                    (0, v.jsx)(`span`, {
                      className: `aa-empty-art`,
                      children: (0, v.jsx)(f, { name: `bag` }),
                    }),
                    (0, v.jsx)(`h2`, {
                      className: `aa-empty-title`,
                      children: e(`shop.noPacks`),
                    }),
                    (0, v.jsx)(`p`, {
                      className: `aa-empty-text`,
                      children: e(`shop.noPacksLead`),
                    }),
                    (0, v.jsx)(i, {
                      className: `aa-btn aa-btn--primary`,
                      to: `/user/wallet`,
                      children: e(`shop.openWallet`),
                    }),
                  ],
                })
              : Qe.length === 0
                ? (0, v.jsxs)(`div`, {
                    className: `aa-empty`,
                    children: [
                      (0, v.jsx)(`span`, {
                        className: `aa-empty-art`,
                        children: (0, v.jsx)(f, { name: `search` }),
                      }),
                      (0, v.jsx)(`h2`, {
                        className: `aa-empty-title`,
                        children: e(`shop.noMatch`),
                      }),
                      (0, v.jsx)(`p`, {
                        className: `aa-empty-text`,
                        children: e(`shop.noMatchLead`),
                      }),
                      (0, v.jsx)(`button`, {
                        className: `aa-btn aa-btn--outline`,
                        type: `button`,
                        onClick: Ze,
                        children: e(`shop.clear`),
                      }),
                    ],
                  })
                : (0, v.jsx)(`div`, {
                    className: `sp-grid`,
                    children: Qe.map((t, n) => {
                      let r = t.remainingForMe != null && t.remainingForMe <= 0,
                        i = t.quote?.payAmount,
                        a = t.quote?.listAmount;
                      return (0, v.jsxs)(
                        `button`,
                        {
                          type: `button`,
                          disabled: r || !G.length,
                          "aria-describedby": y && !G.length ? "payment-status" : undefined,
                          className: `sp-pack aa-card aa-card--hover${j && T?.pkg?.id === t.id ? ` is-selected` : ``}`,
                          style: { animationDelay: `${Math.min(n, 7) * 50}ms` },
                          onClick: () => Ye({ pkg: t, bac: t.amount }),
                          children: [
                            t === best
                              ? element(
                                  "span",
                                  { className: "best-pack" },
                                  txt("Best value", "সেরা মূল্য"),
                                )
                              : null,
                            t.discountPercent
                              ? (0, v.jsxs)(`span`, {
                                  className: `aa-badge aa-badge--gold sp-pack-off`,
                                  children: [t.discountPercent, e(`shop.off`)],
                                })
                              : t.badge
                                ? (0, v.jsx)(`span`, {
                                    className: `aa-badge sp-pack-off`,
                                    children: t.badge,
                                  })
                                : null,
                            packArt(Number(t.amount), s.coin, le(t.image, Be)),
                            (0, v.jsxs)(`span`, {
                              className: `sp-pack-amount`,
                              children: [
                                (0, v.jsx)(h, {
                                  value: Number(t.amount),
                                  format: m,
                                }),
                                (0, v.jsx)(`small`, { children: `BAC` }),
                              ],
                            }),
                            t.bonusBac > 0
                              ? (0, v.jsxs)(`span`, {
                                  className: `aa-badge aa-badge--green`,
                                  children: [
                                    `+`,
                                    m(t.bonusBac),
                                    ` `,
                                    e(`m06.pack.bonus`),
                                  ],
                                })
                              : null,
                            (0, v.jsxs)(`span`, {
                              className: `sp-pack-price`,
                              children: [
                                (0, v.jsx)(`b`, {
                                  children:
                                    i == null
                                      ? `—`
                                      : p(
                                          i,
                                          t.quote?.currency || k,
                                          $e?.decimals ?? 2,
                                        ),
                                }),
                                a != null && i != null && a > i
                                  ? (0, v.jsx)(`s`, {
                                      children: p(
                                        a,
                                        t.quote?.currency || k,
                                        $e?.decimals ?? 2,
                                      ),
                                    })
                                  : null,
                              ],
                            }),
                            element(
                              "span",
                              { className: "pack-saving" },
                              saving(t) > 0
                                ? txt("Save ", "সাশ্রয় ") +
                                    p(
                                      saving(t),
                                      t.quote.currency || k,
                                      $e?.decimals ?? 2,
                                    )
                                : "",
                            ),
                            t.perUserLimit > 0
                              ? (0, v.jsx)(`span`, {
                                  className: `m06-pack-limit`,
                                  children: r
                                    ? e(`m06.pack.limitHit`)
                                    : `${e(`m06.pack.limit`)}: ${t.remainingForMe ?? t.perUserLimit}/${t.perUserLimit}`,
                                })
                              : null,
                            t.activeUntil
                              ? (0, v.jsxs)(`span`, {
                                  className: `m06-pack-limit`,
                                  children: [
                                    e(`m06.pack.until`),
                                    ` `,
                                    new Date(
                                      t.activeUntil,
                                    ).toLocaleDateString(),
                                  ],
                                })
                              : null,
                            y && !G.length ? null : (0, v.jsxs)(`span`, {
                              className: `aa-btn aa-btn--primary aa-btn--block sp-pack-cta`,
                              children: [
                                G.length ? (0, v.jsx)(f, { name: `cart` }) : null,
                                !y ? "…" : r ? e("m06.pack.limitHit") : e(`shop.select`),
                              ],
                            }),
                          ],
                        },
                        t.id,
                      );
                    }),
                  }),
        ],
      }),
      K.length
        ? element(
            "details",
            {
              className: "shop-calculator",
              open: true,
            },
            element("summary", null, e("m06.calc.title"), shopIcon("chevron")),
            element(se, {
              currencies: K,
              defaultCode: k,
              onBuy: et && G.length ? (e) => Ye({ pkg: null, bac: e }) : undefined,
            }),
          )
        : null,
      !wideShop && element(BacRecentActivity, { state: walletSummary }),
      j && T
        ? (0, v.jsx)(`div`, {
            className: `aa-modal-back`,
            onClick: Q,
            children: (0, v.jsxs)(`div`, {
              className: `aa-modal sp-dlg`,
              role: `dialog`,
              "aria-modal": `true`,
              "aria-labelledby": `sec-pay-title`,
              onClick: (e) => e.stopPropagation(),
              children: [
                (0, v.jsxs)(`div`, {
                  className: `aa-modal-head`,
                  children: [
                    (0, v.jsxs)(`h2`, {
                      id: `sec-pay-title`, tabIndex:-1,
                      className: `aa-modal-title`,
                      children: [
                        (0, v.jsx)(`span`, {
                          className: `aa-modal-ico`,
                          children: (0, v.jsx)(f, {
                            name: M ? `card` : `shield`,
                          }),
                        }),
                        element("span",null,M?e("shop.pay"):txt("Deposit BAC","BAC জমা")),
                      ],
                    }),
                    (0, v.jsx)(`button`, {
                      type: `button`,
                      className: `aa-icon-btn`,
                      "aria-label": e(`shop.dialogCancel`),
                      onClick: Q,
                      children: (0, v.jsx)(f, { name: `x` }),
                    }),
                  ],
                }),
                element("div",{className:"deposit-step"},
                  element("span",null,M?txt("2 of 2 · Payment details","২/২ · পেমেন্টের তথ্য"):txt("1 of 2 · Choose payment","১/২ · পেমেন্ট বাছুন")),
                  element("strong",null,element("img",{src:"/assets/bac-coin.webp?v=13",alt:"",width:21,height:21}),Number(T.pkg?.amount??T.bac).toLocaleString(undefined,{maximumFractionDigits:4})," BAC")),
                M
                  ? (0, v.jsxs)(`form`, {
                      className: `sp-proof`,
                      onSubmit: Je,
                      children: [
                        element("p",{className:"quote-status"},txt("Check the amount and recipient before paying. Never share your PIN or OTP.","পেমেন্টের আগে পরিমাণ ও প্রাপক মিলিয়ে নিন। PIN বা OTP কাউকে দেবেন না।")),
                        (0, v.jsxs)(`div`, {
                          className: `sp-break`,
                          children: [
                            (0, v.jsxs)(`div`, {
                              className: `aa-tile`,
                              children: [
                                (0, v.jsx)(`span`, {
                                  className: `aa-tile-lbl`,
                                  children: e(`m06.q.credit`),
                                }),
                                (0, v.jsx)(`span`, {
                                  className: `aa-tile-val`,
                                  children: (0, v.jsx)(u, {
                                    value: U?.creditBac ?? T.bac,
                                  }),
                                }),
                              ],
                            }),
                            (0, v.jsxs)(`div`, {
                              className: `aa-tile aa-tile--violet`,
                              children: [
                                (0, v.jsx)(`span`, {
                                  className: `aa-tile-lbl`,
                                  children: e(`shop.youPay`),
                                }),
                                (0, v.jsx)(`span`, {
                                  className: `aa-tile-val`,
                                  children: $,
                                }),
                              ],
                            }),
                          ],
                        }),
                        J?.warning
                          ? (0, v.jsxs)(`p`, {
                              className: `m06-warn`,
                              children: [
                                (0, v.jsx)(f, { name: `shield` }),
                                (0, v.jsx)(`span`, { children: J.warning }),
                              ],
                            })
                          : null,
                        Y && X
                          ? (0, v.jsxs)(`div`, {
                              className: `sp-crypto${Z ? ` is-expired` : ``}`,
                              children: [
                                (0, v.jsxs)(`div`, {
                                  className: `sp-crypto-timer`,
                                  children: [
                                    (0, v.jsx)(`span`, {
                                      children: e(`shop.cryptoTimer`),
                                    }),
                                    (0, v.jsxs)(`strong`, {
                                      children: [
                                        String(Math.floor(je / 6e4)).padStart(
                                          2,
                                          `0`,
                                        ),
                                        `:`,
                                        String(
                                          Math.floor((je % 6e4) / 1e3),
                                        ).padStart(2, `0`),
                                      ],
                                    }),
                                  ],
                                }),
                                Y.qrCode
                                  ? (0, v.jsx)(`img`, {
                                      className: `sp-crypto-qr`,
                                      src: l(Y.qrCode),
                                      alt: ``,
                                      width: 180,
                                      height: 180,
                                    })
                                  : (0, v.jsx)(`p`, {
                                      className: `aa-help`,
                                      children: e(`shop.cryptoNoQr`),
                                    }),
                                (0, v.jsxs)(`div`, {
                                  className: `sp-addr`,
                                  children: [
                                    (0, v.jsx)(`code`, { children: Y.address }),
                                    (0, v.jsxs)(`button`, {
                                      className: `aa-btn aa-btn--ghost aa-btn--sm`,
                                      type: `button`,
                                      onClick: () => void nt(Y.address),
                                      children: [
                                        (0, v.jsx)(f, { name: `copy` }),
                                        e(`shop.copyAddr`),
                                      ],
                                    }),
                                  ],
                                }),
                                (0, v.jsxs)(`ul`, {
                                  className: `sp-rules`,
                                  children: [
                                    (0, v.jsxs)(`li`, {
                                      children: [
                                        e(`shop.cryptoRuleNet`),
                                        J?.network ? ` (${J.network})` : ``,
                                      ],
                                    }),
                                    (0, v.jsx)(`li`, {
                                      children: e(`shop.cryptoRuleExact`),
                                    }),
                                    (0, v.jsx)(`li`, {
                                      children: e(`shop.cryptoRuleFee`),
                                    }),
                                    (0, v.jsx)(`li`, {
                                      children: e(`shop.cryptoRuleOnce`),
                                    }),
                                    (0, v.jsx)(`li`, {
                                      children: e(`shop.cryptoRuleTime`),
                                    }),
                                  ],
                                }),
                                Z
                                  ? (0, v.jsx)(`p`, {
                                      className: `aa-error`,
                                      children: e(`shop.cryptoExpired`),
                                    })
                                  : null,
                              ],
                            })
                          : Y
                            ? (0, v.jsxs)(`div`, {
                                className: `sp-paybox`,
                                children: [
                                  (0, v.jsxs)(`p`, {
                                    className: `sp-paybox-lead`,
                                    children: [
                                      Ke ? (0, v.jsx)(oe, { kind: Ke }) : null,
                                      (0, v.jsxs)(`span`, {
                                        children: [
                                          e(`shop.sendTo`),
                                          ` `,
                                          (0, v.jsx)(`b`, {
                                            children: J?.channel_name,
                                          }),
                                          ` · `,
                                          $,
                                        ],
                                      }),
                                    ],
                                  }),
                                  (0, v.jsxs)(`div`, {
                                    className: `sp-addr`,
                                    children: [
                                      (0, v.jsx)(`code`, {
                                        children: Y.address,
                                      }),
                                      (0, v.jsxs)(`button`, {
                                        className: `aa-btn aa-btn--ghost aa-btn--sm`,
                                        type: `button`,
                                        onClick: () => void nt(Y.address),
                                        children: [
                                          (0, v.jsx)(f, { name: `copy` }),
                                          e(`shop.copyAddr`),
                                        ],
                                      }),
                                    ],
                                  }),
                                  J?.instructions
                                    ? (0, v.jsx)(`p`, {
                                        className: `aa-help`,
                                        children: J.instructions,
                                      })
                                    : null,
                                ],
                              })
                            : (0, v.jsx)(`p`, {
                                className: `aa-help`,
                                children: e(`shop.noWallet`),
                              }),
                        (0, v.jsxs)(`div`, {
                          className: `aa-grid aa-grid-2 sp-proof-fields`,
                          children: [
                            (0, v.jsxs)(`label`, {
                              className: `aa-field`,
                              children: [
                                (0, v.jsx)(`span`, {
                                  className: `aa-label`,
                                  children: e(`shop.from`),
                                }),
                                (0, v.jsx)(`input`, {
                                  className: `aa-input`,
                                  placeholder: e(`shop.fromPh`),
                                  "aria-label": e(`shop.from`),
                                  value: we, autoComplete:"off", spellCheck:false,
                                  onChange: (e) => Te(e.target.value),
                                  maxLength: 120,
                                }),
                              ],
                            }),
                            (0, v.jsxs)(`label`, {
                              className: `aa-field`,
                              children: [
                                (0, v.jsx)(`span`, {
                                  className: `aa-label`,
                                  children: e(`shop.trx`),
                                }),
                                (0, v.jsx)(`input`, {
                                  className: `aa-input`,
                                  placeholder: e(`shop.trxPh`),
                                  "aria-label": e(`shop.trx`),
                                  value: Se, required:true, autoComplete:"off", spellCheck:false,
                                  onChange: (e) => Ce(e.target.value),
                                  onBlur: (e) => Ce(e.target.value.trim()),
                                  maxLength: 80,
                                  required: !0,
                                }),
                              ],
                            }),
                          ],
                        }),
                        ye
                          ? (0, v.jsx)(`p`, {
                              className: `aa-error`,
                              role:"alert", children: ye,
                            })
                          : null,
                        (0, v.jsxs)(`div`, {
                          className: `aa-modal-actions`,
                          children: [
                            (0, v.jsx)(`button`, {
                              className: `aa-btn aa-btn--outline`,
                              type: `button`,
                              disabled: D,
                              onClick: () => {N(false);w("");retryQuote(n=>n+1);},
                              children: e(`shop.dialogBack`),
                            }),
                            (0, v.jsx)(`button`, {
                              className: `aa-btn aa-btn--primary`,
                              type: `submit`,
                              disabled:
                                D || We || !canPay ||
                                Z ||
                                !J ||
                                !Y ||
                                !U?.ok ||
                                !navigator.onLine,
                              children: e(
                                D ? `wallet.submitting` : `shop.submitDep`,
                              ),
                            }),
                          ],
                        }),
                      ],
                    })
                  : (0, v.jsxs)(`div`, {
                      className: `sp-dlg-grid`,
                      children: [
                        (0, v.jsxs)(`div`, {
                          className: `aa-stack sp-dlg-main`,
                          children: [
                            (0, v.jsxs)(`div`, {
                              className: `aa-grid aa-grid-2 sp-dlg-meta`,
                              children: [
                                (0, v.jsxs)(`div`, {
                                  className: `aa-card aa-card--tint aa-card--tight`,
                                  children: [
                                    (0, v.jsx)(`p`, {
                                      className: `aa-label`,
                                      children: e(`shop.playerEmail`),
                                    }),
                                    (0, v.jsx)(`p`, {
                                      className: `sp-email`,
                                      children: r?.email || `—`,
                                    }),
                                  ],
                                }),
                                T.pkg && element("label",{className:"aa-field"},txt("Agent code (optional)","এজেন্ট কোড (ঐচ্ছিক)"),element("input",{className:"aa-input",value:agentCode,maxLength:12,autoComplete:"off",onChange:ev=>setAgentCode(ev.target.value)})),
(0, v.jsxs)(`div`, {
                                  className: `aa-card aa-card--tight`,
                                  children: [
                                    (0, v.jsx)(`p`, {
                                      className: `aa-label`,
                                      children: e(`shop.coupon`),
                                    }),
                                    B
                                      ? (0, v.jsxs)(`div`, {
                                          className: `sp-coupon-on`,
                                          children: [
                                            (0, v.jsxs)(`span`, {
                                              children: [
                                                (0, v.jsx)(`b`, {
                                                  children: B.code,
                                                }),
                                                (0, v.jsx)(`small`, {
                                                  children:
                                                    U?.coupon?.label || B.label,
                                                }),
                                              ],
                                            }),
                                            (0, v.jsx)(`button`, {
                                              type: `button`,
                                              className: `aa-btn aa-btn--ghost aa-btn--xs`,
                                              onClick: () => {
                                                (V(null), z(``), H(``));
                                              },
                                              children: e(`shop.couponRemove`),
                                            }),
                                          ],
                                        })
                                      : (0, v.jsxs)(`form`, {
                                          className: `sp-coupon`,
                                          onSubmit: (e) => {
                                            (e.preventDefault(), Xe());
                                          },
                                          children: [
                                            (0, v.jsx)(`input`, {
                                              className: `aa-input`,
                                              value: Ie,
                                              placeholder: e(`shop.couponPh`),
                                              "aria-label": e(`shop.coupon`),
                                              maxLength: 40,
                                              autoComplete: `off`,
                                              onChange: (e) =>
                                                z(e.target.value.toUpperCase()),
                                            }),
                                            (0, v.jsx)(`button`, {
                                              className: `aa-btn aa-btn--ghost`,
                                              type: `submit`,
                                              disabled: Re,
                                              children: Re
                                                ? `…`
                                                : e(`shop.couponApply`),
                                            }),
                                          ],
                                        }),
                                    Le
                                      ? (0, v.jsx)(`p`, {
                                          className: `aa-error`,
                                          children: Le,
                                        })
                                      : null,
                                  ],
                                }),
                              ],
                            }),
                            (0, v.jsxs)(`div`, {
                              className: `sp-channels`,
                              children: [
                                (0, v.jsx)(`h3`, {
                                  className: `aa-h3`,
                                  children: e(`shop.channelsTitle`),
                                }),
                                G.length === 0
                                  ? (0, v.jsx)(`p`, {
                                      className: `aa-help`,
                                      children: e(`m06.dep.noChannels`),
                                    })
                                  : null,
                                (0, v.jsx)(`div`, {
                                  className: `sp-ch-grid`,
                                  children: G.map((t) => {
                                    let n = b(t.channel_name),
                                      r = xe === t.id;
                                    return (0, v.jsxs)(
                                      `button`,
                                      {
                                        type: `button`,
                                        className: `sp-ch${r ? ` is-on` : ``}`,
                                        "aria-pressed": r,
                                        onClick: () => {
                                          if (t.id !== xe) {Ce("");Te("");}
                                      (E(t.id),
                                            t.currency && A(t.currency));
                                        },
                                        children: [
                                          n
                                            ? (0, v.jsx)(oe, { kind: n })
                                            : (0, v.jsx)(`span`, {
                                                className: `pay-brand payment-generic`, children:element(f,{name:"card"}),
                                              }),
                                          (0, v.jsxs)(`span`, {
                                            children: [
                                              (0, v.jsx)(`b`, {
                                                children: t.channel_name,
                                              }),
                                              (0, v.jsxs)(`span`, {
                                                className: `m06-ch-meta`,
                                                children: [
                                                  t.currency
                                                    ? (0, v.jsx)(`i`, {
                                                        children: t.currency,
                                                      })
                                                    : null,
                                                  t.network
                                                    ? (0, v.jsx)(`i`, {
                                                        children: t.network,
                                                      })
                                                    : null,
                                                  t.estConfirmMinutes
                                                    ? (0, v.jsx)(`span`, {
                                                        children: ue(
                                                          t.estConfirmMinutes,
                                                          e,
                                                        ),
                                                      })
                                                    : null,
                                                  t.feePercent || t.feeFixedBac
                                                    ? (0, v.jsxs)(`span`, {
                                                        children: [
                                                          e(`m06.q.fee`),
                                                          ` `,
                                                          t.feePercent
                                                            ? `${t.feePercent}%`
                                                            : ``,
                                                          t.feePercent &&
                                                          t.feeFixedBac
                                                            ? ` + `
                                                            : ``,
                                                          t.feeFixedBac
                                                            ? `${m(t.feeFixedBac)} BAC`
                                                            : ``,
                                                        ],
                                                      })
                                                    : null,
                                                ],
                                              }),
                                            ],
                                          }),
                                          (0, v.jsx)(`i`, {
                                            className: `sp-ch-check`,
                                            "aria-hidden": !0,
                                            children: (0, v.jsx)(f, {
                                              name: `check`,
                                            }),
                                          }),
                                        ],
                                      },
                                      t.id,
                                    );
                                  }),
                                }),
                                J?.warning
                                  ? (0, v.jsxs)(`p`, {
                                      className: `m06-warn`,
                                      children: [
                                        (0, v.jsx)(f, { name: `shield` }),
                                        (0, v.jsx)(`span`, {
                                          children: J.warning,
                                        }),
                                      ],
                                    })
                                  : null,
                              ],
                            }),
                          ],
                        }),
                        (0, v.jsxs)(`aside`, {
                          className: `sp-side`,
                          children: [
                          !canPay ? element("p",{className:"m06-warn",role:"status"},e("shop.noWallet"))
                          : We ? element("p",{className:"quote-status",role:"status"},txt("Checking price and fees…","মূল্য ও ফি যাচাই হচ্ছে…"))
                          : ye ? element("div",{className:"quote-status",role:"alert"},ye,
                            element("button",{type:"button",className:"aa-btn aa-btn--outline",onClick:()=>retryQuote(n=>n+1)},txt("Retry","আবার চেষ্টা করুন"))) : null,
                            U && (0, v.jsxs)(`div`, {className: `aa-card aa-card--violet sp-summary`,
                              children: [
                                (0, v.jsx)(`p`, {
                                  className: `aa-label`,
                                  children: e(`shop.orderSummary`),
                                }),
                                (0, v.jsxs)(`div`, {
                                  className: `sp-summary-coin`,
                                  children: [
                                    (0, v.jsx)(`img`, {
                                      src: s.coin,
                                      alt: ``,
                                      width: 54,
                                      height: 54,
                                    }),
                                    (0, v.jsxs)(`div`, {
                                      children: [
                                        (0, v.jsx)(`small`, {
                                          children: e(`m06.q.credit`),
                                        }),
                                        (0, v.jsx)(`strong`, {
                                          children: (0, v.jsx)(h, {
                                            value: U ? U.creditBac : null,
                                            format: m,
                                          }),
                                        }),
                                      ],
                                    }),
                                  ],
                                }),
                                (0, v.jsxs)(`div`, {
                                  className: `sp-summary-pay`,
                                  children: [
                                    (0, v.jsx)(`small`, {
                                      children: e(`shop.youPay`),
                                    }),
                                    (0, v.jsx)(`strong`, { children: $ }),
                                  ],
                                }),
                              ],
                            }),
                            U
                              ? (0, v.jsxs)(`div`, {
                                  className: `m06-quote${We ? ` m06-calc-out is-busy` : ``}`,
                                  "aria-live": `polite`,
                                  children: [
                                    (0, v.jsxs)(`div`, {
                                      className: `m06-quote-row`,
                                      children: [
                                        (0, v.jsx)(`span`, {
                                          children: e(`m06.q.coins`),
                                        }),
                                        (0, v.jsxs)(`b`, {
                                          children: [
                                            (0, v.jsx)(h, {
                                              value: U.grossBac,
                                              format: m,
                                            }),
                                            ` BAC`,
                                          ],
                                        }),
                                      ],
                                    }),
                                    U.packageBonusBac > 0
                                      ? (0, v.jsxs)(`div`, {
                                          className: `m06-quote-row is-bonus`,
                                          children: [
                                            (0, v.jsx)(`span`, {
                                              children: e(`m06.q.pkgBonus`),
                                            }),
                                            (0, v.jsxs)(`b`, {
                                              children: [
                                                `+`,
                                                (0, v.jsx)(h, {
                                                  value: U.packageBonusBac,
                                                  format: m,
                                                }),
                                                ` BAC`,
                                              ],
                                            }),
                                          ],
                                        })
                                      : null,
                                    U.couponBonusBac > 0
                                      ? (0, v.jsxs)(`div`, {
                                          className: `m06-quote-row is-bonus`,
                                          children: [
                                            (0, v.jsx)(`span`, {
                                              children: e(`m06.q.couponBonus`),
                                            }),
                                            (0, v.jsxs)(`b`, {
                                              children: [
                                                `+`,
                                                (0, v.jsx)(h, {
                                                  value: U.couponBonusBac,
                                                  format: m,
                                                }),
                                                ` BAC`,
                                              ],
                                            }),
                                          ],
                                        })
                                      : null,
                                    (0, v.jsxs)(`div`, {
                                      className: `m06-quote-row`,
                                      children: [
                                        (0, v.jsxs)(`span`, {
                                          children: [
                                            e(`m06.q.price`),
                                            U.discountPercent
                                              ? ` (−${U.discountPercent}%)`
                                              : ``,
                                          ],
                                        }),
                                        (0, v.jsx)(`b`, {
                                          children: p(
                                            U.payAmount,
                                            U.currency,
                                            U.currencyDecimals,
                                          ),
                                        }),
                                      ],
                                    }),
                                    U.feeBac > 0
                                      ? (0, v.jsxs)(`div`, {
                                          className: `m06-quote-row`,
                                          children: [
                                            (0, v.jsx)(`span`, {
                                              children: e(`m06.q.fee`),
                                            }),
                                            (0, v.jsx)(`b`, {
                                              children: p(
                                                U.feeAmount,
                                                U.currency,
                                                U.currencyDecimals,
                                              ),
                                            }),
                                          ],
                                        })
                                      : null,
                                    (0, v.jsxs)(`div`, {
                                      className: `m06-quote-row is-total`,
                                      children: [
                                        (0, v.jsx)(`span`, {
                                          children: e(`m06.q.total`),
                                        }),
                                        (0, v.jsx)(`b`, { children: $ }),
                                      ],
                                    }),
                                    (0, v.jsxs)(`span`, {
                                      className: `m06-quote-meta`,
                                      children: [
                                        U.rate
                                          ? `1 ${U.currency} = ${m(U.rate.bacPerUnit)} BAC`
                                          : e(`m06.calc.noRate`),
                                        U.estConfirmMinutes
                                          ? ` · ${e(`m06.q.eta`)} ${ue(U.estConfirmMinutes, e)}`
                                          : ``,
                                      ],
                                    }),
                                    tt.length
                                      ? (0, v.jsx)(`ul`, {
                                          className: `m06-errors`,
                                          children: tt.map((e) =>
                                            (0, v.jsx)(
                                              `li`,
                                              { children: e },
                                              e,
                                            ),
                                          ),
                                        })
                                      : null,
                                  ],
                                })
                              : null,
                            (0, v.jsxs)(`div`, {
                              className: `aa-card aa-card--tight sp-rates`,
                              children: [
                                (0, v.jsx)(`p`, {
                                  className: `aa-label`,
                                  children: e(`shop.ratesTitle`),
                                }),
                                K.slice(0, 5).map((t) =>
                                  (0, v.jsxs)(
                                    `div`,
                                    {
                                      className: `sp-rate`,
                                      children: [
                                        (0, v.jsx)(`span`, {
                                          children: t.code,
                                        }),
                                        (0, v.jsxs)(`b`, {
                                          children: [
                                            t.unitsPerBac == null
                                              ? `—`
                                              : t.unitsPerBac.toLocaleString(
                                                  void 0,
                                                  { maximumFractionDigits: 6 },
                                                ),
                                            ` `,
                                            e(`shop.perCoin`),
                                          ],
                                        }),
                                      ],
                                    },
                                    t.code,
                                  ),
                                ),
                                J?.currency
                                  ? (0, v.jsxs)(`p`, {
                                      className: `aa-badge aa-badge--green sp-usdt`,
                                      children: [
                                        J.currency,
                                        J.network ? ` · ${J.network}` : ``,
                                      ],
                                    })
                                  : (0, v.jsxs)(`label`, {
                                      className: `aa-field`,
                                      children: [
                                        (0, v.jsx)(`span`, {
                                          className: `aa-label`,
                                          children: e(`shop.selectCurrency`),
                                        }),
                                        (0, v.jsx)(`select`, {
                                          className: `aa-select`,
                                          "aria-label":
                                            e(`shop.selectCurrency`),
                                          value: k,
                                          onChange: (e) => A(e.target.value),
                                          children: K.map((e) =>
                                            (0, v.jsxs)(
                                              `option`,
                                              {
                                                value: e.code,
                                                children: [
                                                  e.code,
                                                  ` · `,
                                                  e.name,
                                                ],
                                              },
                                              e.code,
                                            ),
                                          ),
                                        }),
                                      ],
                                    }),
                              ],
                            }),
                            (0, v.jsxs)(`div`, {
                              className: `aa-modal-actions sp-side-actions`,
                              children: [
                                (0, v.jsx)(`button`, {
                                  className: `aa-btn aa-btn--outline`,
                                  type: `button`,
                                  onClick: Q,
                                  children: e(`shop.dialogCancel`),
                                }),
                                (0, v.jsxs)(`button`, {
                                  className: `aa-btn aa-btn--primary`,
                                  type: `button`,
                                  disabled: !J || !canPay || !U?.ok || We || Re,
                                  onClick: () => {
                                    if (!Y) {
                                      t(e(`shop.noWallet`));
                                      return;
                                    }
                                    if ((w(``), X)) {
                                      let e = Date.now() + 9e5;
                                      (F(e), Me(9e5));
                                    } else F(0);
                                    N(!0);
                                  },
                                  children: [
                                    e(`shop.confirmPay`),
                                    (0, v.jsx)(f, { name: `arrow` }),
                                  ],
                                }),
                              ],
                            }),
                          ],
                        }),
                      ],
                    }),
              ],
            }),
          })
        : null,
    ],
  });
}
function AgentShopRoute(){
  const {t}=ee()
  const [params]=useShopParams()
  return params.has("agent") ? element(AgentPortal,{key:params.get("agent"),bn:/[\u0980-\u09ff]/.test(t("shop.title"))}) : element(de)
}
export { AgentShopRoute as ShopPage };
