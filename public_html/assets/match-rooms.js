import { r as e } from "./rolldown-runtime-hePW80VL.js";
import { i as t, t as n } from "./react-BXM82Vr3.js";
import { d as r, l as i, n as a, u as o } from "./router-CCmAQPnP.js";
import { r as s } from "./api-Bf9aQBOU.js";
import { D as c, S as l, Y as u } from "./index-TJeaGhiq.js";
import { n as d } from "./HudContext-B9yUYZ4b.js";
import { g as f } from "./notices-g5tflUPX.js";
import { t as p } from "./UserAvatar-DaprdwET.js";
import { f as ee, l as te, p as ne } from "./motion-CPsePXYc.js";
import { n as m } from "./form-DypbxHj9.js";
import {
  C as re,
  S as h,
  _ as ie,
  d as ae,
  f as g,
  g as oe,
  i as _,
  l as v,
  m as y,
  o as b,
  p as x,
  r as se,
  s as S,
  t as C,
  u as ce,
  v as le,
  w,
} from "./games-4Oz97run.js";
import { t as ue } from "./MatchJoinDialog-CQjBdoIp.js";
var T = e(t(), 1),
  E = n();
function D({
  total: e,
  players: t,
  openLabel: n,
  onReport: r,
  reportLabel: i,
  selfId: a,
}) {
  let o = Math.max(e, t.length, 0),
    s = Array.from({ length: o }, (e, n) => t[n] || null);
  return s.length
    ? (0, E.jsx)(`div`, {
        className: `ba-seats rs-seats`,
        role: `list`,
        children: s.map((e, t) =>
          e
            ? (0, E.jsxs)(
                `div`,
                {
                  className: `ba-seat rs-seat is-filled`,
                  role: `listitem`,
                  children: [
                    (0, E.jsx)(p, {
                      src: e.avatar,
                      name: e.username,
                      size: 44,
                    }),
                    (0, E.jsx)(`span`, {
                      className: `ba-seat-name`,
                      title: e.username,
                      children: e.username,
                    }),
                    r && e.userId && e.userId !== a
                      ? (0, E.jsx)(`button`, {
                          type: `button`,
                          className: `ba-seat-report`,
                          onClick: () => r(e.userId),
                          children: i,
                        })
                      : null,
                  ],
                },
                e.id || t,
              )
            : (0, E.jsxs)(
                `div`,
                {
                  className: `ba-seat rs-seat is-open`,
                  role: `listitem`,
                  children: [
                    (0, E.jsx)(`span`, {
                      className: `ba-seat-mark`,
                      "aria-hidden": !0,
                      children: t + 1,
                    }),
                    (0, E.jsx)(`span`, {
                      className: `ba-seat-name`,
                      children: n,
                    }),
                  ],
                },
                `open-${t}`,
              ),
        ),
      })
    : null;
}
function de({ match: e, onClose: t }) {
  let { t: n } = u(),
    [r, i] = (0, T.useState)(null),
    [a, o] = (0, T.useState)(``),
    [c, l] = (0, T.useState)(!1);
  if (
    ((0, T.useEffect)(() => {
      if (!e) return;
      let t = !1;
      return (
        l(!0),
        o(``),
        i(null),
        S(e.id)
          .then((e) => {
            t || i(e);
          })
          .catch((e) => {
            t || o(s(e) ? e.message : n(`match.seatsFail`));
          })
          .finally(() => {
            t || l(!1);
          }),
        () => {
          t = !0;
        }
      );
    }, [e]),
    (0, T.useEffect)(() => {
      if (!e) return;
      let n = (e) => {
        e.key === `Escape` && t();
      };
      return (
        window.addEventListener(`keydown`, n),
        () => window.removeEventListener(`keydown`, n)
      );
    }, [e, t]),
    !e)
  )
    return null;
  let d = r?.totalPlayer || e.totalPlayer || 0,
    f = r?.participants || [],
    p = r?.participantsCount ?? f.length ?? e.participantsCount ?? 0;
  return (0, E.jsxs)(`div`, {
    className: `play-sheet join-sheet mjd`,
    role: `dialog`,
    "aria-modal": `true`,
    "aria-labelledby": `seats-title`,
    children: [
      (0, E.jsx)(`button`, {
        className: `play-sheet-bg`,
        type: `button`,
        "aria-label": n(`match.close`),
        onClick: t,
      }),
      (0, E.jsxs)(`div`, {
        className: `mjd-card mjd-card--seats`,
        children: [
          (0, E.jsx)(`span`, { className: `mjd-grab`, "aria-hidden": !0 }),
          (0, E.jsxs)(`div`, {
            className: `mjd-top`,
            children: [
              (0, E.jsxs)(`span`, {
                className: `mjd-eyebrow`,
                children: [
                  (0, E.jsx)(`svg`, {
                    viewBox: `0 0 24 24`,
                    fill: `none`,
                    stroke: `currentColor`,
                    strokeWidth: `2`,
                    strokeLinecap: `round`,
                    strokeLinejoin: `round`,
                    "aria-hidden": !0,
                    children: (0, E.jsx)(`path`, {
                      d: `M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20M10 11a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM20 20v-1.5a3.5 3.5 0 0 0-2.6-3.4M15.5 4.2a3.5 3.5 0 0 1 0 6.6`,
                    }),
                  }),
                  n(`match.seatsLead`)
                    .replace(`{used}`, String(p))
                    .replace(`{total}`, String(d || p)),
                ],
              }),
              (0, E.jsx)(`button`, {
                type: `button`,
                className: `mjd-x`,
                onClick: t,
                "aria-label": n(`match.close`),
                children: (0, E.jsx)(`svg`, {
                  viewBox: `0 0 24 24`,
                  fill: `none`,
                  stroke: `currentColor`,
                  strokeWidth: `2.4`,
                  strokeLinecap: `round`,
                  "aria-hidden": !0,
                  children: (0, E.jsx)(`path`, { d: `M6 6l12 12M18 6 6 18` }),
                }),
              }),
            ],
          }),
          (0, E.jsx)(`h2`, {
            id: `seats-title`,
            className: `mjd-title`,
            children: e.matchName,
          }),
          (0, E.jsx)(`div`, {
            className: `mjd-slots mjd-slots--top`,
            children: (0, E.jsx)(`span`, {
              className: `mjd-bar`,
              "aria-hidden": !0,
              children: (0, E.jsx)(`span`, {
                style: {
                  width: `${d > 0 ? Math.min(100, Math.round((p / d) * 100)) : 0}%`,
                },
              }),
            }),
          }),
          a ? (0, E.jsx)(`p`, { className: `mjd-lead`, children: a }) : null,
          c && !r
            ? (0, E.jsx)(`p`, {
                className: `mjd-lead`,
                children: n(`match.seatsLoading`),
              })
            : null,
          (0, E.jsx)(D, {
            total: d,
            players: f,
            openLabel: n(`match.seatOpen`),
          }),
        ],
      }),
    ],
  });
}
var fe = ["all", "joined", "open", "live", "results"];
function O(e) {
  return [...e].sort((e, t) => Number(!!t.isJoined) - Number(!!e.isJoined));
}
function pe(rows, filter, sort, free) {
  const test = {
    joined: (r) => r.isJoined,
    open: x,
    live: isLive,
    results: isDone,
  }[filter];
  const result = rows.filter(
    (r) =>
      (!test || test(r)) &&
      (!free || r.matchType === "free" || !Number(r.entryFee)),
  );
  return sort
    ? result.sort((a, b) => (_(a) - _(b)) * (sort === "highPrize" ? -1 : 1))
    : O(result);
}
function me({ template: e, game: t }) {
  let n = e.indexOf(`{game}`);
  if (n < 0) return (0, E.jsx)(E.Fragment, { children: e });
  let r = e.slice(n + 6),
    i = r.trimEnd().lastIndexOf(` `);
  return (0, E.jsxs)(E.Fragment, {
    children: [
      e.slice(0, n),
      (0, E.jsx)(`em`, { children: t }),
      i > 0
        ? (0, E.jsxs)(E.Fragment, {
            children: [
              r.slice(0, i + 1),
              (0, E.jsx)(`em`, { children: r.slice(i + 1) }),
            ],
          })
        : r,
    ],
  });
}
var k = (0, E.jsx)(`svg`, {
  viewBox: `0 0 24 24`,
  "aria-hidden": !0,
  children: (0, E.jsx)(`path`, {
    fill: `currentColor`,
    d: `M16 1H4c-1.1 0-2 .9-2 2v14h2V3h12V1zm3 4H8c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h11c1.1 0 2-.9 2-2V7c0-1.1-.9-2-2-2zm0 16H8V7h11v14z`,
  }),
});
const make = T.createElement;
const bac = make("img", {
  src: "/assets/bac-coin.webp",
  width: 18,
  height: 18,
  alt: "BAC",
});
const isLive = (room) =>
  ["start", "live", "ongoing"].includes(room.status?.toLowerCase());
const isDone = (room) =>
  ["complete", "completed"].includes(room.status?.toLowerCase());
const startTime = (room) => Date.parse(room.startsAt || room.matchSchedule);
function localDate(room, now, bn) {
  const date = new Date(startTime(room));
  if (!Number.isFinite(date.getTime())) return ae(room.matchSchedule);
  const today = new Date(now),
    next = new Date(now);
  next.setDate(today.getDate() + 1);
  const day = date.toDateString();
  const prefix =
    day === today.toDateString()
      ? bn
        ? "আজ"
        : "Today"
      : day === next.toDateString()
        ? bn
          ? "আগামীকাল"
          : "Tomorrow"
        : null;
  return prefix
    ? prefix +
        ", " +
        date.toLocaleTimeString(undefined, {
          hour: "numeric",
          minute: "2-digit",
        })
    : ae(date.toISOString());
}
function roomStatus(room, now, t, bn) {
  if (isDone(room)) return ["results", t("match.results")];
  if (room.isJoined) return ["joined", t("match.joined")];
  if (isLive(room)) return ["live", t("play.liveBadge")];
  if (!h(room)) return ["full", t("match.full")];
  if (startTime(room) > now) return ["upcoming", bn ? "আসন্ন" : "Upcoming"];
  return ["open", t("match.filterOpen")];
}
function summary(rooms, t, bn) {
  const open = rooms.filter(x);
  const entries = [
    [open.length, t("match.filterOpen")],
    [rooms.filter(isLive).length, t("play.liveBadge")],
    [
      open.reduce((v, room) => v + _(room), 0),
      bn ? "সম্ভাব্য পুরস্কার" : "Est. prize pool",
    ],
  ];
  return make(
    "div",
    { className: "ml-overview" },
    entries.map(([value, label], i) =>
      make(
        "div",
        { key: i },
        make("strong", null, i === 2 ? bac : null, value.toLocaleString()),
        make("span", null, label),
      ),
    ),
  );
}

function A() {
  let { t: e } = u(),
    { gameId: t = `` } = r(),
    n = i(),
    { toast: p, register: S } = d(),
    D = o(),
    O = D?.setBalance,
    [A, j] = (0, T.useState)(null),
    [he, M] = (0, T.useState)(``),
    [ge, _e] = (0, T.useState)(``),
    [N, P] = (0, T.useState)(``),
    [F, I] = T.useState(() => {
      const tab = new URLSearchParams(location.search).get("rooms");
      return fe.includes(tab) ? tab : "all";
    }),
    [L, ve] = (0, T.useState)(``),
    [R, ye] = (0, T.useState)(!1),
    [be, z] = (0, T.useState)(``),
    [B, V] = (0, T.useState)(null),
    [xe, H] = (0, T.useState)(null),
    [U, Se] = (0, T.useState)(!1),
    [Ce, W] = (0, T.useState)(``),
    [G, K] = (0, T.useState)({}),
    q = (0, T.useRef)(new Set()),
    J = (0, T.useRef)(``),
    Y = Number(D?.balance ?? c()?.balance) || 0,
    [sort, setSort] = T.useState(""),
    [free, setFree] = T.useState(false),
    [now, setNow] = T.useState(Date.now),
    bn = /[\u0980-\u09ff]/.test(e("match.filterOpen")),
    X = T.useMemo(() => pe(A || [], F, sort, free), [A, F, sort, free]),
    we = (0, T.useMemo)(
      () =>
        (A || []).some(
          (e) => e.isJoined && !!(G[e.id]?.roomId?.trim() || e.roomId?.trim()),
        ),
      [A, G],
    );
  f("credentials", we);
  T.useLayoutEffect(() => {
    if (!location.hash) window.scrollTo({ top: 0, behavior: "instant" });
  }, [t]);
  T.useEffect(() => {
    if (
      !A?.some(
        (room) =>
          !isDone(room) && !isLive(room) && startTime(room) > Date.now(),
      )
    )
      return;
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, [A]);
  let Te = (0, T.useCallback)(
    async (t) => {
      let n = t.trim();
      if (n && n !== `—`)
        try {
          (await navigator.clipboard.writeText(n), p(e(`match.roomCopied`)));
        } catch {
          p(e(`play.copied`));
        }
    },
    [e, p],
  );
  ((0, T.useEffect)(() => {
    J.current = N;
  }, [N]),
    (0, T.useEffect)(() => {
      let n = !0;
      return (
        b()
          .then((e) => {
            if (!n) return;
            let r = e.find(
              (e) =>
                e.id === t ||
                g(e) === t ||
                e.name.toLowerCase().replace(/\s+/g, ``) === t.toLowerCase(),
            );
            r?.name && M(r.name);
          })
          .catch(() => {}),
        v(t)
          .then((e) => {
            if (!n) return;
            (j(e), M((t) => t || e[0]?.gameName || ``));
            let t = e.find((e) => e.isJoined) || e.find(x) || e[0];
            t && P(t.id);
          })
          .catch((t) => {
            n && (j([]), _e(m(t, e, e(`match.loadFail`))));
          }),
        () => {
          n = !1;
        }
      );
    }, [t, e]),
    (0, T.useEffect)(() => {
      if (!A?.length) return;
      let e = !0;
      for (let t of A)
        t.isJoined &&
          !w(t.id) &&
          (q.current.has(t.id) ||
            (q.current.add(t.id),
            ce(t.id)
              .then((n) => {
                e &&
                  K((e) => ({
                    ...e,
                    [t.id]: {
                      roomId: n.roomId || ``,
                      password: n.password || ``,
                    },
                  }));
              })
              .catch(() => {
                e &&
                  K((e) => ({
                    ...e,
                    [t.id]: e[t.id] || { roomId: ``, password: `` },
                  }));
              })));
      return () => {
        e = !1;
      };
    }, [A]),
    (0, T.useEffect)(() => {
      X.length && (X.some((e) => e.id === N) || P(X[0].id));
    }, [X, N]));
  let Z = (0, T.useCallback)(
      (r) => {
        if (U) return;
        if (r.isJoined) {
          n(`/user/play/${r.id}/detail?from=${t}`);
          return;
        }
        let i = (A || []).find((e) => e.isJoined && e.id !== r.id && x(e));
        if (i) {
          p(
            e(`match.oneAtATime`).replace(
              `{name}`,
              i.matchName || `your current match`,
            ),
          );
          return;
        }
        if (!x(r)) {
          h(r) <= 0
            ? p(e(`match.matchFullToast`))
            : n(`/user/play/${r.id}/detail?from=${t}`);
          return;
        }
        if (r.premiumOnly && !l(c())) {
          p(e(`match.premiumOnlyToast`));
          return;
        }
        (W(w(r.id) ? e(`match.demoDisabled`) : ``), V(r));
      },
      [t, U, A, n, e, p],
    ),
    Ee = (0, T.useCallback)(
      async (r = !1) => {
        if (!B || U) return;
        let i = B,
          a = r ? 0 : Number(i.entryFee) || 0;
        if ((W(``), a > Y)) {
          let t = e(`match.insufficientBalance`);
          (W(t), p(t));
          return;
        }
        if (w(i.id)) {
          let t = e(`match.demoDisabled`);
          (W(t), p(t));
          return;
        }
        Se(!0);
        try {
          try {
            let t = await C(i.id, r);
            if (t && t.canJoin === !1) {
              let n =
                (t.issues || []).filter(Boolean).join(` · `) ||
                e(`match.joinFail`);
              (W(n), p(n));
              return;
            }
          } catch (t) {
            if (s(t) && t.status !== 404) {
              let n = m(t, e, e(`match.joinFail`));
              (W(n), p(n));
              return;
            }
          }
          let o = await y(i.id, !0, r);
          (o?.balance == null
            ? a > 0 && O?.(Math.max(Y - a, 0))
            : O?.(Number(o.balance) || 0),
            (o?.roomId != null || o?.password != null) &&
              (K((e) => ({
                ...e,
                [i.id]: { roomId: o.roomId || ``, password: o.password || `` },
              })),
              q.current.add(i.id)),
            j((e) =>
              (e || []).map((e) =>
                e.id === i.id
                  ? {
                      ...e,
                      isJoined: !0,
                      participantsCount: (e.participantsCount || 0) + 1,
                      roomId: o?.roomId,
                      password: o?.password,
                    }
                  : e,
              ),
            ),
            p(e(`match.joinedSuccessfully`)),
            V(null),
            W(``),
            n(
              `/user/play/${i.id}/detail?from=${encodeURIComponent(t)}#match-room`,
            ));
        } catch (t) {
          let n = m(t, e, e(`match.joinFail`));
          (W(n), p(n));
        } finally {
          Se(!1);
        }
      },
      [Y, B, t, U, n, O, e, p],
    );
  (0, T.useEffect)(
    () =>
      S({
        quickJoin: () => {
          let t = X,
            n = t.find((e) => e.id === J.current && x(e)) || t.find(x);
          if (!n) {
            p(e(`match.noOpen`));
            return;
          }
          Z(n);
        },
        copyRoom: () => p(e(`match.roomSoon`)),
        ready: () => p(e(`match.joinFirst`)),
        leave: () => p(e(`match.leaveHint`)),
        matchDetails: () => {
          let r = J.current;
          r ? n(`/user/play/${r}/detail?from=${t}`) : p(e(`match.selectFirst`));
        },
        openChat: () => p(e(`match.chatHint`)),
        share: async () => {
          try {
            await navigator.clipboard.writeText(window.location.href);
          } catch {
            window.getSelection()?.selectAllChildren(document.body);
          }
          p(e(`match.linkCopied`));
        },
        leaderboard: () => {
          let r = (A || []).find(
            (e) => (e.status || ``).toLowerCase() === `complete`,
          );
          r
            ? n(`/user/play/${r.id}/result?from=${t}`)
            : p(e(`match.noComplete`));
        },
      }),
    [X, t, A, n, S, Z, e, p],
  );
  let Q = {
      live: e("play.liveBadge"),
      results: e("match.results"),
      all: e(`match.filterAll`),
      joined: e(`match.filterJoined`),
      open: e(`match.filterOpen`),
      highPrize: e(`match.filterHighPrize`),
      lowPrize: e(`match.filterLowPrize`),
      free: e(`match.filterFree`),
    },
    De = (A || []).filter(x).length,
    Oe = (A || []).filter((e) => e.isJoined).length,
    $ = (t, n) => {
      let r = e(t);
      return r === t ? n : r;
    },
    ke = (0, T.useMemo)(
      () =>
        Array.from(
          new Set((A || []).map((e) => (e.map || ``).trim()).filter(Boolean)),
        ).sort(),
      [A],
    ),
    Ae = be.trim().toLowerCase(),
    je = X.filter(
      (e) =>
        (!L || (e.map || ``).trim() === L) &&
        (!Ae ||
          `${e.matchName} ${e.map || ``} ${e.teamType || ``}`
            .toLowerCase()
            .includes(Ae)),
    );
  return (0, E.jsxs)(`main`, {
    className: `aa-page ml-page`,
    children: [
      (0, E.jsxs)(`nav`, {
        className: `ml-crumbs aa-rise`,
        "aria-label": e(`match.rooms`),
        children: [
          (0, E.jsxs)(a, {
            className: `ml-crumb ml-crumb--back`,
            to: `/user/play`,
            children: [
              (0, E.jsx)(`svg`, {
                viewBox: `0 0 24 24`,
                "aria-hidden": !0,
                children: (0, E.jsx)(`path`, {
                  fill: `currentColor`,
                  d: `M11 5l-7 7 7 7 1.4-1.4L7.8 13H20v-2H7.8l4.6-4.6L11 5Z`,
                }),
              }),
              e(`match.backGames`),
              (0, E.jsx)(`svg`, {
                className: `ml-crumb-sep`,
                viewBox: `0 0 24 24`,
                fill: `none`,
                "aria-hidden": !0,
                children: (0, E.jsx)(`path`, {
                  d: `m9 6 6 6-6 6`,
                  stroke: `currentColor`,
                  strokeWidth: `2.4`,
                  strokeLinecap: `round`,
                  strokeLinejoin: `round`,
                }),
              }),
            ],
          }),
          (0, E.jsxs)(`span`, {
            className: `ml-crumb ml-crumb--here`,
            children: [
              (0, E.jsx)(`i`, { className: `ml-dot`, "aria-hidden": !0 }),
              e(`match.rooms`),
            ],
          }),
        ],
      }),
      (0, E.jsxs)(`header`, {
        className: `ml-head aa-rise`,
        children: [
          (0, E.jsxs)(`div`, {
            className: `aa-grow`,
            children: [
              (0, E.jsx)(`h1`, {
                className: "aa-h1 ml-h1",
                children: [
                  make(
                    "svg",
                    {
                      key: "pad",
                      viewBox: "0 0 24 24",
                      width: 26,
                      height: 26,
                      fill: "none",
                      stroke: "currentColor",
                      strokeWidth: 2,
                      strokeLinecap: "round",
                      "aria-hidden": true,
                    },
                    make("path", {
                      d: "M7 6h10c4 0 4 4 5 10q0 6-5 1H7q-5 5-5-1C3 10 3 6 7 6ZM6 12h4m-2-2v4m7-1h.1m2-2h.1",
                    }),
                  ),
                  he || e("nav.play"),
                ],
              }),
              (0, E.jsx)(`p`, {
                className: `aa-lead ml-lead`,
                children: e(`match.listLead`),
              }),
            ],
          }),
          A?.length ? summary(A, e, bn) : null,
        ],
      }),
      A === null
        ? (0, E.jsx)(`div`, {
            className: `ml-grid`,
            "aria-busy": `true`,
            children: Array.from({ length: 4 }).map((e, t) =>
              (0, E.jsx)(`div`, { className: `ml-card--skel aa-skel` }, t),
            ),
          })
        : A.length === 0
          ? (0, E.jsxs)(`div`, {
              className: `aa-empty ml-empty`,
              children: [
                (0, E.jsx)(`span`, {
                  className: `aa-empty-art`,
                  "aria-hidden": !0,
                  children: (0, E.jsxs)(`svg`, {
                    viewBox: `0 0 24 24`,
                    fill: `none`,
                    stroke: `currentColor`,
                    strokeWidth: `1.8`,
                    strokeLinecap: `round`,
                    children: [
                      (0, E.jsx)(`path`, {
                        d: `M5 4h14v4a4 4 0 0 1-3 3.9V13a4 4 0 0 1-8 0v-1.1A4 4 0 0 1 5 8V4Z`,
                      }),
                      (0, E.jsx)(`path`, { d: `M9 21h6M12 17v4` }),
                    ],
                  }),
                }),
                (0, E.jsx)(`h2`, {
                  className: `aa-empty-title`,
                  children: ge || e(`match.none`),
                }),
                (0, E.jsx)(`p`, {
                  className: `aa-empty-text`,
                  children: e(`match.noneLead`),
                }),
                (0, E.jsx)(a, {
                  className: `aa-btn aa-btn--primary aa-btn--pill`,
                  to: `/user/play`,
                  children: e(`match.chooseGame`),
                }),
              ],
            })
          : (0, E.jsxs)(E.Fragment, {
              children: [
                (0, E.jsxs)(`div`, {
                  className: `ml-controls aa-rise-2`,
                  children: [
                    (0, E.jsx)(`div`, {
                      className: `ml-tabs`,
                      role: `tablist`,
                      "aria-label": e(`match.filters`),
                      children: fe.map((e) =>
                        (0, E.jsx)(
                          `button`,
                          {
                            type: `button`,
                            role: `tab`,
                            "aria-selected": F === e,
                            className: `ml-tab${F === e ? ` is-active` : ``}`,
                            onClick: () => I(e),
                            children: Q[e],
                          },
                          e,
                        ),
                      ),
                    }),
                    (0, E.jsxs)(`div`, {
                      className: "ml-tools",
                      children: [
                        make(
                          "select",
                          {
                            className: "ml-sort",
                            "aria-label": bn ? "পুরস্কার সাজান" : "Sort by prize",
                            value: sort,
                            onChange: (event) => setSort(event.target.value),
                          },
                          make("option", { value: "" }, bn ? "সাজান" : "Sort"),
                          make("option", { value: "highPrize" }, Q.highPrize),
                          make("option", { value: "lowPrize" }, Q.lowPrize),
                        ),
                        (0, E.jsxs)(`label`, {
                          className: `ml-select`,
                          children: [
                            (0, E.jsxs)(`select`, {
                              value: L,
                              onChange: (e) => ve(e.target.value),
                              "aria-label": e(`match.map`),
                              children: [
                                (0, E.jsx)(`option`, {
                                  value: ``,
                                  children: $(`match.allMaps`, `All Maps`),
                                }),
                                ke.map((e) =>
                                  (0, E.jsx)(
                                    `option`,
                                    { value: e, children: e },
                                    e,
                                  ),
                                ),
                              ],
                            }),
                            (0, E.jsx)(`svg`, {
                              viewBox: `0 0 24 24`,
                              fill: `none`,
                              "aria-hidden": !0,
                              children: (0, E.jsx)(`path`, {
                                d: `m6 9 6 6 6-6`,
                                stroke: `currentColor`,
                                strokeWidth: `2.6`,
                                strokeLinecap: `round`,
                                strokeLinejoin: `round`,
                              }),
                            }),
                          ],
                        }),
                        R
                          ? (0, E.jsx)(`input`, {
                              className: `ml-search`,
                              type: `search`,
                              autoFocus: !0,
                              value: be,
                              onChange: (e) => z(e.target.value),
                              placeholder: $(
                                `match.searchRooms`,
                                `Search rooms`,
                              ),
                              "aria-label": $(
                                `match.searchRooms`,
                                `Search rooms`,
                              ),
                            })
                          : (0, E.jsx)(`span`, { className: `ml-tools-gap` }),
                        (0, E.jsx)(`button`, {
                          type: `button`,
                          className: `ml-tool${R ? ` is-on` : ``}`,
                          "aria-label": $(`match.searchRooms`, `Search rooms`),
                          "aria-pressed": R,
                          onClick: () => {
                            (R && z(``), ye(!R));
                          },
                          children: (0, E.jsxs)(`svg`, {
                            viewBox: `0 0 24 24`,
                            fill: `none`,
                            "aria-hidden": !0,
                            children: [
                              (0, E.jsx)(`circle`, {
                                cx: `11`,
                                cy: `11`,
                                r: `6.5`,
                                stroke: `currentColor`,
                                strokeWidth: `2.2`,
                              }),
                              (0, E.jsx)(`path`, {
                                d: `m16 16 4.5 4.5`,
                                stroke: `currentColor`,
                                strokeWidth: `2.2`,
                                strokeLinecap: `round`,
                              }),
                            ],
                          }),
                        }),
                        (0, E.jsx)(`button`, {
                          type: `button`,
                          className: `ml-tool ml-tool--filter${free ? ` is-on` : ``}`,
                          "aria-label": `${e(`match.filters`)}: ${Q.free}`,
                          title: Q.free,
                          "aria-pressed": free,
                          onClick: () => setFree(!free),
                          children: (0, E.jsx)(`svg`, {
                            viewBox: `0 0 24 24`,
                            "aria-hidden": !0,
                            children: (0, E.jsx)(`path`, {
                              fill: `currentColor`,
                              d: `M3.5 4h17a1 1 0 0 1 .8 1.6L14.5 14v5.4a1 1 0 0 1-1.5.86l-3-1.8a1 1 0 0 1-.5-.86V14L2.7 5.6A1 1 0 0 1 3.5 4Z`,
                            }),
                          }),
                        }),
                      ],
                    }),
                  ],
                }),
                je.length === 0
                  ? (0, E.jsxs)(`div`, {
                      className: `aa-empty ml-empty`,
                      children: [
                        (0, E.jsx)(`h2`, {
                          className: `aa-empty-title`,
                          children: e(`match.filterEmpty`),
                        }),
                        (0, E.jsx)(`p`, {
                          className: `aa-empty-text`,
                          children: e(`match.filterEmptyLead`),
                        }),
                        (0, E.jsx)(`button`, {
                          type: `button`,
                          className: `aa-btn aa-btn--outline aa-btn--pill aa-btn--sm`,
                          onClick: () => {
                            (I("all"),
                              ve(""),
                              z(""),
                              setFree(false),
                              setSort(""));
                          },
                          children: e(`match.filterAll`),
                        }),
                      ],
                    })
                  : (0, E.jsx)(`div`, {
                      className: `ml-grid aa-rise-3`,
                      role: `list`,
                      children: je.map((n) => {
                        let r = x(n),
                          i = h(n) === 0,
                          o = n.participantsCount || 0,
                          s = n.totalPlayer || 0,
                          c = _(n),
                          l = se(n),
                          u = le(n.map),
                          d =
                            s > 0
                              ? Math.min(100, Math.round((o / s) * 100))
                              : 0,
                          f = G[n.id],
                          p = n.isJoined
                            ? f?.roomId?.trim() || n.roomId?.trim() || `—`
                            : ``,
                          m = n.isJoined
                            ? f?.password?.trim() || n.password?.trim() || `—`
                            : ``,
                          v = (n.status || ``).toLowerCase(),
                          y = isDone(n),
                          b = isLive(n),
                          [state, label] = roomStatus(n, now, e, bn),
                          S = `/user/play/${n.id}/detail?from=${t}`,
                          C = (0, E.jsx)(`svg`, {
                            viewBox: `0 0 24 24`,
                            "aria-hidden": !0,
                            children: (0, E.jsx)(`path`, {
                              fill: `currentColor`,
                              d: `M13 5l7 7-7 7-1.4-1.4 4.6-4.6H4v-2h12.2l-4.6-4.6L13 5Z`,
                            }),
                          }),
                          ce = y
                            ? (0, E.jsxs)(a, {
                                className: `ml-btn ml-btn--primary`,
                                to: `/user/play/${n.id}/result?from=${t}`,
                                onClick: (e) => e.stopPropagation(),
                                children: [
                                  bn ? "ফলাফল দেখুন" : "View Results",
                                  C,
                                ],
                              })
                            : n.isJoined
                              ? (0, E.jsxs)(a, {
                                  className: `ml-btn ml-btn--primary`,
                                  to: `/user/play/${n.id}/detail?from=${encodeURIComponent(t)}#match-room`,
                                  onClick: (e) => e.stopPropagation(),
                                  children: ["✓ ", e("match.lobby"), C],
                                })
                              : r
                                ? (0, E.jsxs)(`button`, {
                                    type: `button`,
                                    className: `ml-btn ml-btn--primary`,
                                    onClick: (e) => {
                                      (e.stopPropagation(), Z(n));
                                    },
                                    children: [
                                      $(`match.joinNow`, `Join Now`),
                                      C,
                                    ],
                                  })
                                : (0, E.jsx)("button", {
                                    type: "button",
                                    className: `ml-btn ml-btn--primary is-off`,
                                    disabled: true,
                                    onClick: (event) => event.stopPropagation(),
                                    "aria-disabled": `true`,
                                    children: e(
                                      i ? `match.full` : `match.view`,
                                    ),
                                  });
                        return (0, E.jsxs)(
                          `article`,
                          {
                            role: `listitem`,
                            tabIndex: 0,
                            className: `ml-card${N === n.id ? ` is-selected` : ``}${n.isJoined ? ` is-joined` : ``}`,
                            onClick: () => {
                              (P(n.id), H(n));
                            },
                            onKeyDown: (e) => {
                              e.key === `Enter` &&
                                e.target === e.currentTarget &&
                                (e.preventDefault(), P(n.id), H(n));
                            },
                            children: [
                              (0, E.jsxs)(`div`, {
                                className: `ml-art`,
                                "data-map": u ? u.toLowerCase() : void 0,
                                "data-game": u
                                  ? void 0
                                  : g({ name: n.gameName, banner: n.banner }),
                                children: [
                                  (0, E.jsx)(`img`, {
                                    src: l,
                                    srcSet: re(l, 640, 960),
                                    sizes: `(max-width: 680px) 40vw, 240px`,
                                    alt: ``,
                                    width: 640,
                                    height: 260,
                                    loading: `lazy`,
                                    decoding: `async`,
                                    onError: (e) => {
                                      let t = e.currentTarget,
                                        r = ie(n.map);
                                      if (
                                        r &&
                                        t.getAttribute(`src`) !== r &&
                                        !t.src.endsWith(r)
                                      ) {
                                        (t.removeAttribute(`srcset`),
                                          (t.src = r));
                                        return;
                                      }
                                      let i = oe({ name: n.gameName });
                                      if (
                                        t.getAttribute(`src`) === i ||
                                        t.src.endsWith(i)
                                      ) {
                                        t.style.display = `none`;
                                        return;
                                      }
                                      (t.removeAttribute(`srcset`),
                                        (t.src = i));
                                    },
                                  }),
                                  (0, E.jsx)(`span`, {
                                    className: "ml-state is-" + state,
                                    children: label,
                                  }),
                                  (0, E.jsxs)(`span`, {
                                    className: `ml-art-map`,
                                    children: [
                                      (0, E.jsx)(`svg`, {
                                        viewBox: `0 0 24 24`,
                                        "aria-hidden": !0,
                                        children: (0, E.jsx)(`path`, {
                                          fill: `currentColor`,
                                          d: `M12 2a7 7 0 0 1 7 7c0 5.25-7 13-7 13S5 14.25 5 9a7 7 0 0 1 7-7Zm0 4.5A2.5 2.5 0 1 0 12 11.5a2.5 2.5 0 0 0 0-5Z`,
                                        }),
                                      }),
                                      n.map || e(`match.mapTbd`),
                                    ],
                                  }),
                                ],
                              }),
                              (0, E.jsxs)(`div`, {
                                className: `ml-body`,
                                children: [
                                  (0, E.jsxs)(`div`, {
                                    className: `ml-top`,
                                    children: [
                                      (0, E.jsx)(`h3`, {
                                        className: `ml-title`,
                                        title: n.matchName,
                                        children: n.matchName,
                                      }),
                                      (0, E.jsxs)(`span`, {
                                        className: `ml-mode`,
                                        children: [
                                          (0, E.jsxs)(`svg`, {
                                            viewBox: `0 0 24 24`,
                                            fill: `none`,
                                            stroke: `currentColor`,
                                            strokeWidth: `2`,
                                            strokeLinecap: `round`,
                                            strokeLinejoin: `round`,
                                            "aria-hidden": !0,
                                            children: [
                                              (0, E.jsx)(`path`, {
                                                d: `M6 11h4M8 9v4M15 12h.01M18 10h.01`,
                                              }),
                                              (0, E.jsx)(`path`, {
                                                d: `M17.3 5H6.7a4 4 0 0 0-4 3.6C2.2 12 2 14.5 2 16a3 3 0 0 0 3 3c1 0 1.5-.5 2-1l1.4-1.4A2 2 0 0 1 9.8 16h4.4a2 2 0 0 1 1.4.6L17 18c.5.5 1 1 2 1a3 3 0 0 0 3-3c0-1.5-.2-4-.7-7.4a4 4 0 0 0-4-3.6Z`,
                                              }),
                                            ],
                                          }),
                                          n.teamType || `Solo`,
                                        ],
                                      }),
                                    ],
                                  }),
                                  (0, E.jsxs)(`p`, {
                                    className: `ml-time`,
                                    children: [
                                      (0, E.jsxs)(`svg`, {
                                        viewBox: `0 0 24 24`,
                                        fill: `none`,
                                        stroke: `currentColor`,
                                        strokeWidth: `2`,
                                        strokeLinecap: `round`,
                                        strokeLinejoin: `round`,
                                        "aria-hidden": !0,
                                        children: [
                                          (0, E.jsx)(`rect`, {
                                            x: `3.5`,
                                            y: `5`,
                                            width: `17`,
                                            height: `15.5`,
                                            rx: `2.5`,
                                          }),
                                          (0, E.jsx)(`path`, {
                                            d: `M8 3v4M16 3v4M3.5 10h17`,
                                          }),
                                        ],
                                      }),
                                      localDate(n, now, bn),
                                      !y && !b && startTime(n) > now
                                        ? make(
                                            "span",
                                            { className: "ml-cd aa-num" },
                                            bn ? "শুরু হতে " : "Starts in ",
                                            make(te, {
                                              target:
                                                n.startsAt || n.matchSchedule,
                                              display: "compact",
                                              module: "tournaments",
                                              expired: "",
                                            }),
                                          )
                                        : null,
                                      n.premiumOnly
                                        ? (0, E.jsx)(`span`, {
                                            className: `ml-premium`,
                                            children: `Premium`,
                                          })
                                        : null,
                                    ],
                                  }),
                                  (0, E.jsxs)(`div`, {
                                    className: `ml-info`,
                                    children: [
                                      (0, E.jsxs)(`div`, {
                                        className: `ml-cell`,
                                        children: [
                                          (0, E.jsx)(`span`, {
                                            className: `ml-cell-lbl`,
                                            children: e(`match.entry`),
                                          }),
                                          (0, E.jsx)(`span`, {
                                            className: `ml-cell-val aa-num`,
                                            children:
                                              n.matchType === `free` ||
                                              !n.entryFee
                                                ? (0, E.jsx)(`span`, {
                                                    className: `ml-free`,
                                                    children: e(`match.free`),
                                                  })
                                                : make(
                                                    T.Fragment,
                                                    null,
                                                    bac,
                                                    Number(
                                                      n.entryFee,
                                                    ).toLocaleString(),
                                                  ),
                                          }),
                                        ],
                                      }),
                                      (0, E.jsxs)(`div`, {
                                        className: `ml-cell ml-cell--prize`,
                                        children: [
                                          (0, E.jsxs)(`span`, {
                                            children: [
                                              (0, E.jsx)(`span`, {
                                                className: `ml-cell-lbl`,
                                                children: $(
                                                  `match.prizePool`,
                                                  `Prize Pool`,
                                                ),
                                              }),
                                              (0, E.jsx)(`span`, {
                                                className: `ml-cell-val aa-num${c > 0 ? `` : ` is-none`}`,
                                                children:
                                                  c > 0
                                                    ? make(
                                                        T.Fragment,
                                                        null,
                                                        bac,
                                                        c.toLocaleString(),
                                                      )
                                                    : $(
                                                        `match.noPrize`,
                                                        `No prize`,
                                                      ),
                                              }),
                                            ],
                                          }),
                                        ],
                                      }),
                                      (0, E.jsxs)(`div`, {
                                        className: `ml-cell`,
                                        children: [
                                          (0, E.jsx)(`span`, {
                                            className: `ml-cell-lbl`,
                                            children: bn
                                              ? "খেলোয়াড়"
                                              : "Players",
                                          }),
                                          (0, E.jsxs)(`span`, {
                                            className: `ml-cell-val aa-num`,
                                            children: [o, `/`, s],
                                          }),
                                        ],
                                      }),
                                    ],
                                  }),
                                  (0, E.jsxs)(`div`, {
                                    className: "ml-fill",
                                    children: [
                                      !y && r && s - o <= 5
                                        ? make(
                                            "small",
                                            { className: "ml-left" },
                                            bn
                                              ? s - o + "টি বাকি"
                                              : "Only " +
                                                  (s - o) +
                                                  (s - o === 1
                                                    ? " slot left"
                                                    : " slots left"),
                                          )
                                        : null,
                                      (0, E.jsx)(`span`, {
                                        className: `ml-bar`,
                                        "aria-hidden": !0,
                                        children: (0, E.jsx)(`span`, {
                                          style: {
                                            width: d + "%",
                                            background:
                                              d >= 90
                                                ? "#e23c56"
                                                : d >= 70
                                                  ? "#ef8a26"
                                                  : "var(--aa-grad)",
                                          },
                                        }),
                                      }),
                                      (0, E.jsx)(`span`, {
                                        className: `ml-pct aa-num`,
                                        children: d + "%",
                                      }),
                                    ],
                                  }),
                                  (0, E.jsxs)(`div`, {
                                    className: `ml-actions`,
                                    children: [
                                      ce,
                                      (0, E.jsx)(a, {
                                        className: `ml-btn ml-btn--outline`,
                                        to: S,
                                        onClick: (e) => e.stopPropagation(),
                                        children: $(`match.details`, `Details`),
                                      }),
                                    ],
                                  }),
                                ],
                              }),
                              n.isJoined
                                ? (0, E.jsxs)(`div`, {
                                    className: `ml-room`,
                                    children: [
                                      (0, E.jsxs)(`div`, {
                                        className: `ml-room-row`,
                                        children: [
                                          (0, E.jsx)(`span`, {
                                            className: `ml-room-lbl`,
                                            children: e(`match.roomIdLabel`),
                                          }),
                                          (0, E.jsx)(`span`, {
                                            className: `ml-room-val aa-mono`,
                                            title: p,
                                            children: p,
                                          }),
                                          p === `—`
                                            ? null
                                            : (0, E.jsx)(`button`, {
                                                type: `button`,
                                                className: `ml-copy`,
                                                "aria-label": e(`match.copyId`),
                                                title: e(`match.copyId`),
                                                onClick: (e) => {
                                                  (e.stopPropagation(), Te(p));
                                                },
                                                children: k,
                                              }),
                                        ],
                                      }),
                                      (0, E.jsxs)(`div`, {
                                        className: `ml-room-row`,
                                        children: [
                                          (0, E.jsx)(`span`, {
                                            className: `ml-room-lbl`,
                                            children: e(`match.passLabel`),
                                          }),
                                          (0, E.jsx)(`span`, {
                                            className: `ml-room-val aa-mono`,
                                            title: m,
                                            children: m,
                                          }),
                                          m === `—`
                                            ? null
                                            : (0, E.jsx)(`button`, {
                                                type: `button`,
                                                className: `ml-copy`,
                                                "aria-label":
                                                  e(`match.copyPass`),
                                                title: e(`match.copyPass`),
                                                onClick: (e) => {
                                                  (e.stopPropagation(), Te(m));
                                                },
                                                children: k,
                                              }),
                                        ],
                                      }),
                                    ],
                                  })
                                : null,
                            ],
                          },
                          n.id,
                        );
                      }),
                    }),
              ],
            }),
      (0, E.jsx)(ue, {
        match: B,
        balance: Y,
        joining: U,
        error: Ce,
        onClose: () => {
          U || (V(null), W(``));
        },
        onConfirm: (e) => void Ee(e),
      }),
      (0, E.jsx)(de, { match: xe, onClose: () => H(null) }),
    ],
  });
}
export { A as MatchListPage };
