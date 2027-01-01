import { i as react, t as jsxRuntime } from "./react-BXM82Vr3.js";
import { n as Link } from "./router-Dk8Vd9mm.js";
import { j as request, u as useI18n } from "./index-BmIxVlxY.js";

const { useEffect, useState } = react();
const { jsx, jsxs } = jsxRuntime();
const receiptKinds = new Set(["deposit", "withdrawal", "transfer", "order"]);

function formatTime(value, zone) {
  try {
    return new Intl.DateTimeFormat(undefined, {
      dateStyle: "medium",
      timeStyle: "short",
      timeZone: zone,
    }).format(new Date(value));
  } catch {
    return "";
  }
}

function helpUrl(row) {
  const origin =
    location.hostname === "127.0.0.1" || location.hostname === "localhost"
      ? location.protocol + "//" + location.hostname + ":8137"
      : "https://battleasia.gg";
  const url = new URL("/user/support/tickets/new", origin);
  url.searchParams.set("category", "wallet");
  if (receiptKinds.has(row.kind)) {
    url.searchParams.set("linkedType", row.kind);
    url.searchParams.set("linkedId", row.id);
  } else if (row.kind === "game" || row.kind === "reward") {
    url.searchParams.set("linkedType", "transaction");
    url.searchParams.set("linkedId", row.id);
  }
  if (row.reference)
    url.searchParams.set("subject", "Help with " + row.reference);
  return url.href;
}

export function BacWalletOverview({ summary, balance, hidden, toggleBalance, bn }) {
  const { t } = useI18n();
  const label = (key, fallback) => {
    const translated = t(key);
    return translated === key ? fallback : translated;
  };
  const formatter = new Intl.NumberFormat(undefined, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
  const amount = balance;
  return jsxs("section", {
    className: "bac-shop-overview",
    "aria-label": label("m06.glance.title", "BAC wallet overview"),
    children: [
      jsxs("div", {
        className: "bac-shop-exact",
        children: [
          el(
            "div",
            { className: "balance-title" },
            el("h2", null, bn ? "ব্যবহারযোগ্য ব্যালান্স" : "Available balance"),
            el(
              "button",
              {
                type: "button",
                onClick: toggleBalance,
                "aria-label": hidden ? (bn?"ব্যালান্স দেখান":"Show balance") : (bn?"ব্যালান্স লুকান":"Hide balance"),
              },
              shopIcon(hidden ? "hidden" : "eye"),
            ),
          ),
          jsxs("div", {
            className: "bac-shop-balance-value",
            children: [
              jsx("img", {
                src: "/assets/bac-coin.webp?v=14",
                width: 34,
                height: 34,
                alt: "",
              }),
              jsx("span", {
                children: hidden
                  ? "••••••"
                  : amount == null
                    ? "—"
                    : formatter.format(amount),
              }),
              jsx("small", { children: "BAC" }),
            ],
          }),
          summary && !hidden && el("div", {className:"wallet-breakdown"},
            el("span",null,bn?"P2P লক · ":"P2P locked · ",formatter.format(summary.lockedBac)," BAC"),
            el("span",null,bn?"মোট · ":"Total · ",formatter.format(summary.totalBac)," BAC")),
          jsxs("div", {
            className: "bac-shop-actions",
            children: [
              jsx("a", {
                href: "#bac-packages",
                children: [
                  shopIcon("deposit"),
                  bn ? label("m06.glance.deposit", "Buy BAC") : "Deposit",
                ],
              }),
              jsx(Link, {
                to: "/user/wallet?withdraw=1",
                children: [
                  shopIcon("withdraw"),
                  bn ? label("m06.glance.withdraw", "Withdraw") : "Withdraw",
                ],
              }),
              jsx(Link, {
                to: "/user/transfer",
                children: [
                  shopIcon("transfer"),
                  bn ? label("m06.glance.transfer", "Send BAC") : "Transfer",
                ],
              }),
              jsxs(Link, {to: "/user/shop?agent=p2p", children: [shopIcon("p2p"), "P2P"]}),
            ],
          }),
        ],
      }),
    ],
  });
}

export function BacRecentActivity({ state }) {
  const { t } = useI18n();
  const label = (key, fallback) => {
    const translated = t(key);
    return translated === key ? fallback : translated;
  };
  const formatter = new Intl.NumberFormat(undefined, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
  const rows = state.data?.recent ?? [];

  const activity = rows.length
    ? el(
        "div",
        { className: "wallet-rows" },
        rows.slice(0, 3).map((row) => {
          const incoming = row.direction === "in",
            waiting = ["pending", "processing", "on_hold"].includes(row.status);
          const tone = waiting ? "waiting" : incoming ? "credit" : "debit";
          return el(
            "details",
            {
              className: "wallet-row " + tone,
              key: row.key ?? row.kind + "-" + row.id,
            },
            el(
              "summary",
              null,
              el(
                "i",
                null,
                shopIcon(
                  waiting
                    ? "clock"
                    : row.kind === "withdrawal"
                      ? "withdraw"
                      : row.kind,
                ),
              ),
              el(
                "div",
                null,
                el("strong", null, row.title),
                el(
                  "small",
                  null,
                  formatTime(row.createdAt, state.data.timezone),
                ),
                row.status && el("span", {className:"bac-activity-status","data-status":row.status},
                  label("m06.status." + row.status, row.status),
                ),
              ),
              el(
                "b",
                null,
                (incoming ? "+" : "−") +
                  formatter.format(Math.abs(Number(row.amountBac) || 0)),
              ),
              shopIcon("chevron"),
            ),
            el(
              "div",
              { className: "row-actions" },
              el("small", null, row.reference),
              row.receipt && receiptKinds.has(row.kind)
                ? el(
                    Link,
                    {
                      to:
                        "/user/wallet/receipt/" +
                        row.kind +
                        "/" +
                        encodeURIComponent(row.id),
                    },
                    label("m06.glance.receipt", "Receipt"),
                  )
                : null,
              el("a", { href: helpUrl(row) }, label("m06.getHelp", "Get help")),
            ),
          );
        }),
      )
    : jsx("p", {
        role: "status",
        children: state.error
          ? label(
              "m06.glance.fail",
              "Recent activity is unavailable. You can still open your wallet history.",
            )
          : state.data
            ? label("m06.glance.none", "No wallet activity yet.")
            : label("common.loading", "Loading recent activity…"),
      });

  return jsxs("section", {
    className: "bac-shop-overview",
    children: [
      jsxs("div", {
        className: "bac-shop-activity",
        children: [
          jsxs("div", {
            className: "bac-shop-activity-head",
            children: [
              jsx("h2", {
                children: label("m06.glance.recent", "Recent activity"),
              }),
              jsx(Link, {
                to: "/user/wallet?tab=history",
                children: label("m06.glance.all", "Full history"),
              }),
            ],
          }),
          activity,
        ],
      }),
    ],
  });
}

const el = react().createElement;
const paths = {
  deposit: "M12 3v13m-5-5 5 5 5-5M4 17v4h16v-4",
  withdraw: "M12 16V3m-5 5 5-5 5 5M4 17v4h16v-4",
  p2p: "M15 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M12 7a3.5 3.5 0 1 1-7 0 3.5 3.5 0 1 1 7 0M16 4a3.5 3.5 0 0 1 0 7M22 21v-2a4 4 0 0 0-4-4",
  transfer: "M3 7h17l-4-4m5 14H4l4 4",
  eye: "M2 12Q12 -4 22 12Q12 28 2 12ZM9 12a3 3 0 1 0 6 0 3 3 0 1 0-6 0",
  hidden: "M3 3l18 18M9 5Q16 3 22 12l-3 4M5 7l-3 5q6 9 14 6",
  reward: "M3 9h18v4H3zM5 13v8h14v-8M12 9v12M12 9C-2 7 9-4 12 9c14-2 3-13 0 0",
  order: "M4 7h16l1 14H3zM8 9V6a4 4 0 0 1 8 0v3",
  clock: "M12 7v5l3 2M2 12a10 10 0 1 0 20 0 10 10 0 1 0-20 0",
  card: "M2 5h20v14H2zM2 10h20M6 15h3",
  check: "M4 12l5 5L20 6",
  chevron: "m6 9 6 6 6-6",
};
export function shopIcon(name) {
  return el(
    "svg",
    {
      viewBox: "0 0 24 24",
      width: 18,
      height: 18,
      "aria-hidden": true,
      stroke: "currentColor",
      strokeWidth: 1.9,
      strokeLinecap: "round",
      strokeLinejoin: "round",
      fill: "none",
    },
    el("path", { d: paths[name] || paths.order }),
  );
}
export function packArt(amount, coin, custom) {
  const tier =
    amount >= 5000
      ? 5
      : amount >= 2500
        ? 4
        : amount >= 1000
          ? 3
          : amount >= 500
            ? 2
            : 1;
  const img = (name, src = coin) =>
    el("img", {
      alt: "",
      className: name,
      src,
      width: 96,
      height: 96,
      decoding: "async",
    });
  return el(
    "span",
    { className: "sp-pack-art", "aria-hidden": true },
    custom
      ? img("custom-art", custom)
      : el(
          "span",
          { className: "coin-set tier-" + tier },
          tier === 5 ? el("span", { className: "chest-lid" }) : null,
          tier >= 3 ? el("span", { className: "coin-stack" }) : null,
          tier >= 4 ? el("span", { className: "coin-stack extra" }) : null,
          tier === 2 || tier === 5 ? img("left") : null,
          tier === 2 || tier === 5 ? img("right") : null,
          tier === 5 ? el("span", { className: "chest" }) : null,
          img("front"),
        ),
  );
}
export function ShopStats({ packs, orders, bn }) {
  const [filter, choose] = useState("all");
  const [opened, show] = useState(false);
  const done = (row) =>
    ["approved", "completed", "success", "credited"].includes(row.status);
  const list =
    orders?.filter(
      (row) =>
        filter === "all" ||
        (filter === "completed" ? done(row) : row.status === filter),
    ) || [];
  const tabs = bn
    ? ["সব", "অপেক্ষায়", "সম্পন্ন", "বাতিল"]
    : ["All", "Pending", "Completed", "Rejected"];
  const stats = [
    [
      "clock",
      orders?.filter((r) => r.status === "pending").length,
      bn ? "অপেক্ষায়" : "Pending deposits",
    ],
    ["check", orders?.filter(done).length, bn ? "সম্পন্ন" : "Completed deposits"],
  ];
  return el(
    "section",
    { className: "pack-heading" },
    el("div", { className: "pack-title-row" },
      el("h2", { className: "aa-h2" }, bn ? "প্যাক বাছুন" : "Choose your pack", el("span", null, packs?.length ?? "—")),
      el("button", {className:"shop-toggle", type:"button", "aria-expanded":opened, onClick:()=>show(!opened)}, bn ? "ডিপোজিট অর্ডার" : "Deposit orders", shopIcon("chevron")),
    ),
    opened && stats.some(([,count])=>count>0) &&
    el(
      "div",
      { className: "shop-totals" },
      stats.filter(([,count]) => count > 0).map(([icon, count, title]) =>
        el(
          "div",
          { key: icon },
          el("i", null, shopIcon(icon)),
          el("div", null, el("b", null, count ?? "—"), el("span", null, title)),
        ),
      ),

    ),
    opened
      ? el(
          "div",
          { className: "deposit-orders" },
          el(
            "div",
            { className: "order-filters" },
            ["all", "pending", "completed", "rejected"].map((id, i) =>
              el(
                "button",
                {
                  type: "button",
                  key: id,
                  "aria-pressed": filter === id,
                  onClick: () => choose(id),
                },
                tabs[i],
              ),
            ),
          ),
          el(
            "small",
            null,
            bn ? "সাম্প্রতিক ডিপোজিট " : "Recent deposits · ",
            orders?.length ?? "—",
          ),
          !list.length
            ? el("p", null, bn ? "কোনো অর্ডার নেই" : "No matching orders")
            : list.map((row) =>
                el(
                  Link,
                  {
                    key: row.id,
                    to:
                      "/user/wallet/receipt/deposit/" +
                      encodeURIComponent(row.id),
                  },
                  el(
                    "span",
                    null,
                    row.reference || "#" + row.id,
                    el("small", null, formatTime(row.createdAt)),
                  ),
                  el("span", null, row.status),
                  el("b", null, (row.creditBac ?? row.coinAmount ?? "?") + " BAC"),
                ),
              ),
        )
      : null,
  );
}

export function useBacSummary(balance) {
  const [state, setState] = useState({ data: null, error: false });

  useEffect(() => {
    const controller = new AbortController();
    request("/api/v2/wallet/summary?recent=3", { signal: controller.signal })
      .then((result) => {
        const data = result.data ?? result;
        if (!controller.signal.aborted) setState({ data, error: false });
      })
      .catch(() => {
        if (!controller.signal.aborted)
          setState((current) => ({ ...current, error: true }));
      });
    return () => controller.abort();
  }, [balance]);

  return state;
}
