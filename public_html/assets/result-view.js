const __vite__mapDeps = (
  i,
  m = __vite__mapDeps,
  d = m.f ||
    (m.f = [
      "assets/WinBurst-BgWhXm9k.js",
      "assets/react-BXM82Vr3.js",
      "assets/rolldown-runtime-hePW80VL.js",
    ]),
) => i.map((i) => d[i]);
import { r as e } from "./rolldown-runtime-hePW80VL.js";
import { i as t, t as n } from "./react-BXM82Vr3.js";
import { d as r, n as i, p as a, u as o } from "./router-CCmAQPnP.js";
import { r as s } from "./api-Bf9aQBOU.js";
import { D as c, Y as l } from "./index-TJeaGhiq.js";
import { a as u } from "./social-x38IysCO.js";
import { n as d } from "./HudContext-B9yUYZ4b.js";
import { t as f } from "./UserAvatar-DaprdwET.js";
import { a as p, h as m } from "./earn-CqjkaULY.js";
import { p as h } from "./motion-CPsePXYc.js";
import { c as g, d as _ } from "./games-4Oz97run.js";
import { E as v } from "./support-BYEr5Iht.js";
import { t as y } from "./CoinValue-QsD8S1Kf.js";
import { t as b } from "./p1-BxzEq4kM.js";
import {
  d as x,
  l as S,
  o as C,
  s as w,
  u as T,
} from "./m01-tournament-ClyWqn3g.js";
import { t as E } from "./tier-D4eN1DZ6.js";
var D = e(t(), 1),
  O = n();
function k({ rows: e, team: t, cumulative: n, meId: r }) {
  let { t: i } = l();
  return (0, O.jsx)(`div`, {
    className: `aa-table-wrap m01-points-wrap`,
    children: (0, O.jsxs)(`table`, {
      className: `aa-table m01-points`,
      children: [
        (0, O.jsx)(`thead`, {
          children: (0, O.jsxs)(`tr`, {
            children: [
              (0, O.jsx)(`th`, { children: `#` }),
              (0, O.jsx)(`th`, {
                children: i(t ? `m01.pts.team` : `result.player`),
              }),
              n
                ? (0, O.jsx)(`th`, {
                    className: `m01-num`,
                    children: i(`m01.pts.played`),
                  })
                : (0, O.jsx)(`th`, {
                    className: `m01-num`,
                    children: i(`m01.pts.place`),
                  }),
              (0, O.jsx)(`th`, {
                className: `m01-num`,
                children: i(`result.kills`),
              }),
              (0, O.jsx)(`th`, {
                className: `m01-num m01-hide-sm`,
                children: i(`m01.pts.placePts`),
              }),
              (0, O.jsx)(`th`, {
                className: `m01-num m01-hide-sm`,
                children: i(`m01.pts.killPts`),
              }),
              (0, O.jsx)(`th`, {
                className: `m01-num`,
                children: i(`m01.pts.total`),
              }),
            ],
          }),
        }),
        (0, O.jsx)(`tbody`, {
          children: e.map((e) => {
            let i = !!(r && e.members.some((e) => e.userId === r));
            return (0, O.jsxs)(
              `tr`,
              {
                className: `${i ? `is-mine` : ``}${e.rank <= 3 ? ` is-top${e.rank}` : ``}`,
                children: [
                  (0, O.jsx)(`td`, {
                    children: (0, O.jsx)(`span`, {
                      className: `m01-rank aa-num`,
                      children: e.rank,
                    }),
                  }),
                  (0, O.jsxs)(`td`, {
                    children: [
                      (0, O.jsx)(`b`, {
                        className: `m01-pts-name`,
                        children: e.name,
                      }),
                      t
                        ? (0, O.jsx)(`span`, {
                            className: `m01-members`,
                            children: e.members.map((e) =>
                              (0, O.jsx)(
                                `small`,
                                {
                                  title: e.gameUid || ``,
                                  children: e.ign || e.username,
                                },
                                `${e.userId}-${e.username}`,
                              ),
                            ),
                          })
                        : e.members[0]?.ign
                          ? (0, O.jsx)(`small`, {
                              className: `m01-members aa-mono`,
                              children: e.members[0].ign,
                            })
                          : null,
                    ],
                  }),
                  (0, O.jsx)(`td`, {
                    className: `m01-num aa-num`,
                    children: n ? e.matches : (e.placement ?? `—`),
                  }),
                  (0, O.jsx)(`td`, {
                    className: `m01-num aa-num`,
                    children: e.kills,
                  }),
                  (0, O.jsx)(`td`, {
                    className: `m01-num aa-num m01-hide-sm`,
                    children: e.placementPoints,
                  }),
                  (0, O.jsx)(`td`, {
                    className: `m01-num aa-num m01-hide-sm`,
                    children: e.killPoints,
                  }),
                  (0, O.jsx)(`td`, {
                    className: `m01-num`,
                    children: (0, O.jsx)(`b`, {
                      className: `m01-total aa-num`,
                      children: e.total,
                    }),
                  }),
                ],
              },
              e.key,
            );
          }),
        }),
      ],
    }),
  });
}
function A({ matchId: e, meId: t }) {
  let { t: n } = l(),
    [r, a] = (0, D.useState)(null),
    [o, s] = (0, D.useState)(!1),
    [c, u] = (0, D.useState)(`match`);
  if (
    ((0, D.useEffect)(() => {
      let t = !0,
        n = () =>
          w(e)
            .then((e) => t && a(e))
            .catch(() => t && s(!0));
      n();
      let r = window.setInterval(() => {
        document.visibilityState === `visible` && n();
      }, 3e4);
      return () => {
        ((t = !1), window.clearInterval(r));
      };
    }, [e]),
    o)
  )
    return (0, O.jsx)(`p`, {
      className: `aa-muted`,
      children: n(`m01.pts.fail`),
    });
  if (!r)
    return (0, O.jsx)(`div`, {
      className: `aa-skel`,
      style: { minHeight: 180 },
    });
  let d = r.mode !== `solo`,
    f = r.series;
  return (0, O.jsxs)(`section`, {
    className: `m01-standings`,
    "aria-label": n(`m01.pts.title`),
    children: [
      (0, O.jsxs)(`div`, {
        className: `m01-standings-head`,
        children: [
          (0, O.jsx)(`p`, {
            className: `aa-muted m01-scoring`,
            children: n(`m01.pts.scoring`)
              .replace(`{mode}`, r.mode)
              .replace(
                `{p}`,
                r.scoring.placement.slice(0, 5).join(`/`) +
                  (r.scoring.placement.length > 5 ? `…` : ``),
              )
              .replace(`{k}`, String(r.scoring.kill)),
          }),
          f
            ? (0, O.jsxs)(`div`, {
                className: `aa-pills m01-switch`,
                role: `tablist`,
                children: [
                  (0, O.jsx)(`button`, {
                    type: `button`,
                    role: `tab`,
                    "aria-selected": c === `match`,
                    className: `aa-pill${c === `match` ? ` is-active` : ``}`,
                    onClick: () => u(`match`),
                    children: r.roundLabel || n(`m01.pts.thisMatch`),
                  }),
                  (0, O.jsx)(`button`, {
                    type: `button`,
                    role: `tab`,
                    "aria-selected": c === `series`,
                    className: `aa-pill${c === `series` ? ` is-active` : ``}`,
                    onClick: () => u(`series`),
                    children: n(`m01.pts.overall`),
                  }),
                ],
              })
            : null,
        ],
      }),
      c === `series` && f
        ? (0, O.jsxs)(O.Fragment, {
            children: [
              (0, O.jsx)(`div`, {
                className: `m01-bracket`,
                "aria-label": n(`m01.pts.bracket`),
                children: f.rounds.map((t) =>
                  (0, O.jsxs)(
                    `div`,
                    {
                      className: `m01-round`,
                      children: [
                        (0, O.jsx)(`h3`, {
                          className: `m01-round-title`,
                          children: t.label,
                        }),
                        t.matches.map((t) =>
                          (0, O.jsxs)(
                            i,
                            {
                              to: `/user/play/${t.id}/result`,
                              className: `m01-bmatch${t.id === e ? ` is-here` : ``}`,
                              children: [
                                (0, O.jsx)(`b`, { children: t.matchName }),
                                (0, O.jsx)(`small`, {
                                  children:
                                    t.status === `complete`
                                      ? n(`match.results`)
                                      : t.status,
                                }),
                                (0, O.jsxs)(`ol`, {
                                  children: [
                                    t.top.map((e) =>
                                      (0, O.jsxs)(
                                        `li`,
                                        {
                                          children: [
                                            (0, O.jsxs)(`span`, {
                                              children: [e.rank, `. `, e.name],
                                            }),
                                            (0, O.jsx)(`b`, {
                                              className: `aa-num`,
                                              children: e.total,
                                            }),
                                          ],
                                        },
                                        e.name,
                                      ),
                                    ),
                                    t.hasResults
                                      ? null
                                      : (0, O.jsx)(`li`, {
                                          className: `aa-muted`,
                                          children: n(`result.pending`),
                                        }),
                                  ],
                                }),
                              ],
                            },
                            t.id,
                          ),
                        ),
                      ],
                    },
                    t.roundNo,
                  ),
                ),
              }),
              (0, O.jsx)(k, {
                rows: f.standings,
                team: d,
                cumulative: !0,
                meId: t,
              }),
            ],
          })
        : r.rows.length && r.hasResults
          ? (0, O.jsx)(k, { rows: r.rows, team: d, meId: t })
          : (0, O.jsxs)(`div`, {
              className: `aa-empty`,
              children: [
                (0, O.jsx)(`h3`, {
                  className: `aa-empty-title`,
                  children: n(`result.pending`),
                }),
                (0, O.jsx)(`p`, {
                  className: `aa-empty-text`,
                  children: n(`m01.pts.empty`),
                }),
              ],
            }),
    ],
  });
}
var j = [`pending_review`, `verified`, `credited`];
const el = D.createElement;
const proofDate = new Intl.DateTimeFormat("en-GB", {
  timeZone: "Asia/Dhaka",
  day: "2-digit",
  month: "short",
  year: "numeric",
  hour: "numeric",
  minute: "2-digit",
  hour12: true,
});
function M(value) {
  if (!value) return "";
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? ""
    : proofDate.format(date) + " (Dhaka)";
}
function formatReason(reason) {
  return reason?.replace(
    /\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})/g,
    (value) => M(value) || value,
  );
}
const icon = (path, cls) =>
  el(
    "svg",
    {
      className: cls,
      viewBox: "0 0 24 24",
      width: 18,
      height: 18,
      fill: "none",
      stroke: "currentColor",
      strokeWidth: 2,
      strokeLinejoin: "round",
      strokeLinecap: "round",
      "aria-hidden": true,
    },
    el("path", { d: path }),
  );
const crown = icon("M3 6l5 5 4-8 4 8 5-5-2 11H5ZM6 21h12", "result-crown");
const shareIcon = icon(
  "M12 15V3m-5 5 5-5 5 5M4 13v7h16v-7",
  "result-share-icon",
);
function ProofPanel({ children, closed, status, bn }) {
  const [expanded, toggle] = D.useState(false);
  const compact = closed && !expanded;
  return el(
    "section",
    {
      className: "aa-card m01-proof aa-rise-2",
      id: "match-proof",
      "aria-labelledby": "m01-proof-title",
      "data-phase": status || "empty",
    },
    el(
      "div",
      { className: "result-proof-head" },
      children[0],
      closed
        ? el(
            "button",
            {
              type: "button",
              "aria-controls": "proof-body",
              "aria-expanded": !compact,
              onClick: () => toggle(!expanded),
            },
            bn ? "সময় শেষ" : "Windows closed",
            icon("m6 9 6 6 6-6", "proof-arrow"),
          )
        : null,
    ),
    el("div", { id: "proof-body", hidden: compact }, children.slice(1)),
  );
}
function N(e) {
  return e.startsWith(`/uploads/`) ? `/api${e}` : e;
}
function P({ matchId: e, onToast: t }) {
  let { t: n } = l(),
    [r, i] = (0, D.useState)(null),
    [a, o] = (0, D.useState)(!1),
    [c, u] = (0, D.useState)([]),
    [d, f] = (0, D.useState)(``),
    [p, m] = (0, D.useState)(null),
    [h, g] = (0, D.useState)(``),
    [_, v] = (0, D.useState)(!1),
    [y, b] = (0, D.useState)(``),
    [w, E] = (0, D.useState)(``),
    [k, A] = (0, D.useState)(!1),
    P = (0, D.useRef)(null);
  (0, D.useEffect)(() => {
    let t = !0;
    return (
      C(e)
        .then((e) => t && i(e))
        .catch(() => t && o(!0)),
      () => {
        t = !1;
      }
    );
  }, [e]);
  let F = (0, D.useMemo)(
    () => c.map((e) => ({ f: e, url: URL.createObjectURL(e) })),
    [c],
  );
  if (
    ((0, D.useEffect)(
      () => () => F.forEach((e) => URL.revokeObjectURL(e.url)),
      [F],
    ),
    a || !r || !r.isParticipant)
  )
    return null;
  let { proof: I, window: L, requirements: R, dispute: z } = r,
    B =
      L.proofOpen &&
      (!I || I.status === `pending_review` || I.status === `rejected`),
    V = [...R.imageTypes, ...(R.videoAllowed ? R.videoTypes : [])].join(`,`);
  function H(e) {
    if (!e) return;
    g(``);
    let t = [...c];
    for (let r of Array.from(e)) {
      let e = R.imageTypes.includes(r.type),
        i = R.videoAllowed && R.videoTypes.includes(r.type);
      if (!e && !i) {
        g(`${r.name}: ${n(`m01.proof.badType`)}`);
        continue;
      }
      if (r.size > (e ? R.maxImageBytes : R.maxVideoBytes)) {
        g(
          `${r.name}: ${n(`m01.proof.tooBig`)} ${S(e ? R.maxImageBytes : R.maxVideoBytes)}`,
        );
        continue;
      }
      t.push(r);
    }
    let r = t.filter((e) => e.type.startsWith(`image/`)),
      i = t.filter((e) => e.type.startsWith(`video/`));
    if (r.length > R.maxScreenshots || i.length > R.maxVideos) {
      g(
        n(`m01.proof.tooMany`)
          .replace(`{s}`, String(R.maxScreenshots))
          .replace(`{v}`, String(R.maxVideos)),
      );
      return;
    }
    (u(t), P.current && (P.current.value = ``));
  }
  async function U() {
    if (c.length && p === null) {
      if (R.screenshotRequired && !c.some((e) => e.type.startsWith(`image/`))) {
        g(n(`m01.proof.needShot`));
        return;
      }
      (g(``), m(0));
      try {
        let r = await x(e, c, d.trim(), m);
        (i((e) => e && { ...e, proof: r }),
          u([]),
          f(``),
          t(n(`m01.proof.sent`)));
      } catch (e) {
        g(s(e) ? e.message : n(`m01.proof.fail`));
      } finally {
        m(null);
      }
    }
  }
  async function W(r) {
    if ((r.preventDefault(), !(y.trim().length < 3 || k))) {
      A(!0);
      try {
        let r = await T(e, y.trim(), w.trim());
        (i((e) => e && { ...e, dispute: r }),
          v(!1),
          t(`${n(`m01.dispute.sent`)} ${r.reference}`));
      } catch (e) {
        t(s(e) ? e.message : n(`m01.dispute.fail`));
      } finally {
        A(!1);
      }
    }
  }
  let G = I?.status,
    K = G === `rejected`,
    q = G ? j.indexOf(G) : -1;
  return (0, O.jsxs)(ProofPanel, {
    status: G,
    bn: /[\u0980-\u09ff]/.test(n("m01.proof.title")),
    closed:
      !L.proofOpen &&
      !L.disputeOpen &&
      !z &&
      !K &&
      G !== "pending_review" &&
      [L.proofClosesAt, L.disputeClosesAt].every(
        (v) => Date.parse(v) < Date.now(),
      ),
    children: [
      (0, O.jsxs)(`div`, {
        className: `aa-card-head`,
        children: [
          (0, O.jsx)(`h2`, {
            id: `m01-proof-title`,
            className: `aa-h2`,
            children: n(`m01.proof.title`),
          }),
          I
            ? (0, O.jsx)(`span`, {
                className: `m01-pill is-${I.status}`,
                children: n(`m01.proof.st.${I.status}`),
              })
            : null,
        ],
      }),
      (0, O.jsx)(`ol`, {
        className: `m01-steps${K ? ` is-rejected` : ``}`,
        "aria-label": n(`m01.proof.timeline`),
        children: j.map((e, t) => {
          let r = !K && q >= t,
            i = I?.history?.filter((t) => t.to === e).pop()?.at;
          return (0, O.jsxs)(
            `li`,
            {
              className: `m01-stepi${r ? ` is-done` : ``}${!K && q === t ? ` is-current` : ``}`,
              children: [
                (0, O.jsx)(`span`, {
                  className: `m01-stepi-dot`,
                  "aria-hidden": !0,
                  children: r ? `✓` : t + 1,
                }),
                (0, O.jsxs)(`span`, {
                  className: `m01-stepi-lbl`,
                  children: [
                    n(`m01.proof.st.${e}`),
                    r && i ? (0, O.jsx)(`small`, { children: M(i) }) : null,
                  ],
                }),
              ],
            },
            e,
          );
        }),
      }),
      K
        ? (0, O.jsxs)(`p`, {
            className: `m01-proof-reject`,
            role: `alert`,
            children: [
              (0, O.jsxs)(`b`, { children: [n(`m01.proof.st.rejected`), `:`] }),
              ` `,
              I?.rejectionReason || `—`,
              L.proofOpen ? ` ${n(`m01.proof.reupload`)}` : ``,
            ],
          })
        : null,
      I?.status === `credited` && I.creditedAmount
        ? (0, O.jsx)(`p`, {
            className: `m01-proof-credit`,
            children: n(`m01.proof.credited`).replace(
              `{n}`,
              I.creditedAmount.toLocaleString(),
            ),
          })
        : null,
      I?.files.length
        ? (0, O.jsx)(`ul`, {
            className: `m01-thumbs`,
            children: I.files.map((e) =>
              (0, O.jsx)(
                `li`,
                {
                  children:
                    e.kind === `video`
                      ? (0, O.jsx)(`video`, {
                          src: N(e.url),
                          controls: !0,
                          preload: `metadata`,
                        })
                      : (0, O.jsx)(`a`, {
                          href: N(e.url),
                          target: `_blank`,
                          rel: `noreferrer`,
                          children: (0, O.jsx)(`img`, {
                            src: N(e.url),
                            alt: e.name || n(`m01.proof.shot`),
                            loading: `lazy`,
                          }),
                        }),
                },
                e.url,
              ),
            ),
          })
        : null,
      B
        ? (0, O.jsxs)(`div`, {
            className: `m01-upload`,
            children: [
              (0, O.jsxs)(`label`, {
                className: `m01-drop`,
                children: [
                  (0, O.jsx)(`input`, {
                    ref: P,
                    type: `file`,
                    multiple: !0,
                    accept: V,
                    onChange: (e) => H(e.target.files),
                  }),
                  (0, O.jsx)(`b`, {
                    children: n(I ? `m01.proof.replace` : `m01.proof.pick`),
                  }),
                  (0, O.jsx)(`small`, {
                    children: n(`m01.proof.limits`)
                      .replace(`{s}`, String(R.maxScreenshots))
                      .replace(`{is}`, S(R.maxImageBytes))
                      .replace(`{v}`, String(R.maxVideos))
                      .replace(`{vs}`, S(R.maxVideoBytes)),
                  }),
                ],
              }),
              F.length
                ? (0, O.jsx)(`ul`, {
                    className: `m01-thumbs is-new`,
                    children: F.map(({ f: e, url: t }, r) =>
                      (0, O.jsxs)(
                        `li`,
                        {
                          children: [
                            e.type.startsWith(`video/`)
                              ? (0, O.jsx)(`video`, { src: t, muted: !0 })
                              : (0, O.jsx)(`img`, { src: t, alt: e.name }),
                            (0, O.jsx)(`button`, {
                              type: `button`,
                              className: `m01-thumb-x`,
                              "aria-label": n(`m01.proof.remove`),
                              onClick: () => u(c.filter((e, t) => t !== r)),
                              children: `×`,
                            }),
                          ],
                        },
                        t,
                      ),
                    ),
                  })
                : null,
              (0, O.jsx)(`textarea`, {
                className: `aa-input m01-note`,
                rows: 2,
                maxLength: 1e3,
                value: d,
                onChange: (e) => f(e.target.value),
                placeholder: n(`m01.proof.notePh`),
              }),
              h
                ? (0, O.jsx)(`p`, {
                    className: `m01-form-err`,
                    role: `alert`,
                    children: h,
                  })
                : null,
              (0, O.jsxs)(`div`, {
                className: `m01-upload-actions`,
                children: [
                  (0, O.jsx)(`button`, {
                    type: `button`,
                    className: `aa-btn aa-btn--primary aa-btn--pill`,
                    disabled: !c.length || p !== null,
                    onClick: () => void U(),
                    children:
                      p === null
                        ? n(`m01.proof.submit`)
                        : `${n(`m01.proof.uploading`)} ${p}%`,
                  }),
                  L.proofClosesAt
                    ? (0, O.jsx)(`small`, {
                        className: `aa-muted`,
                        children: n(`m01.proof.closes`).replace(
                          `{t}`,
                          M(L.proofClosesAt),
                        ),
                      })
                    : null,
                ],
              }),
              p === null
                ? null
                : (0, O.jsx)(`span`, {
                    className: `aa-progress m01-progress`,
                    "aria-hidden": !0,
                    children: (0, O.jsx)(`span`, { style: { width: `${p}%` } }),
                  }),
            ],
          })
        : I
          ? null
          : (0, O.jsx)(`p`, {
              className: `aa-muted m01-proof-wait`,
              children:
                formatReason(L.proofBlockedReason) || n(`m01.proof.closed`),
            }),
      (0, O.jsx)(`div`, {
        className: `m01-dispute`,
        children: z
          ? (0, O.jsxs)(`p`, {
              children: [
                (0, O.jsx)(`b`, { children: z.reference }),
                ` · `,
                n(`m01.dispute.status`),
                `: `,
                (0, O.jsx)(`span`, {
                  className: `m01-pill is-dispute`,
                  children: z.status,
                }),
              ],
            })
          : L.disputeOpen
            ? _
              ? (0, O.jsxs)(`form`, {
                  className: `m01-dispute-form`,
                  onSubmit: W,
                  children: [
                    (0, O.jsxs)(`select`, {
                      className: `aa-input`,
                      value: y,
                      onChange: (e) => b(e.target.value),
                      required: !0,
                      children: [
                        (0, O.jsx)(`option`, {
                          value: ``,
                          children: n(`m01.dispute.pick`),
                        }),
                        (0, O.jsx)(`option`, {
                          value: `Wrong placement`,
                          children: n(`m01.dispute.r.place`),
                        }),
                        (0, O.jsx)(`option`, {
                          value: `Wrong kill count`,
                          children: n(`m01.dispute.r.kills`),
                        }),
                        (0, O.jsx)(`option`, {
                          value: `Prize not credited`,
                          children: n(`m01.dispute.r.prize`),
                        }),
                        (0, O.jsx)(`option`, {
                          value: `Cheating / teaming`,
                          children: n(`m01.dispute.r.cheat`),
                        }),
                        (0, O.jsx)(`option`, {
                          value: `Other`,
                          children: n(`m01.dispute.r.other`),
                        }),
                      ],
                    }),
                    (0, O.jsx)(`textarea`, {
                      className: `aa-input`,
                      rows: 3,
                      maxLength: 4e3,
                      value: w,
                      onChange: (e) => E(e.target.value),
                      placeholder: n(`m01.dispute.descPh`),
                    }),
                    (0, O.jsxs)(`div`, {
                      className: `m01-upload-actions`,
                      children: [
                        (0, O.jsx)(`button`, {
                          className: `aa-btn aa-btn--primary aa-btn--pill aa-btn--sm`,
                          type: `submit`,
                          disabled: k || y.length < 3,
                          children: n(`m01.dispute.submit`),
                        }),
                        (0, O.jsx)(`button`, {
                          className: `aa-btn aa-btn--ghost aa-btn--pill aa-btn--sm`,
                          type: `button`,
                          onClick: () => v(!1),
                          children: n(`match.cancel`),
                        }),
                      ],
                    }),
                  ],
                })
              : (0, O.jsxs)(`button`, {
                  type: `button`,
                  className: `m01-link`,
                  onClick: () => v(!0),
                  children: [
                    n(`m01.dispute.open`),
                    L.disputeClosesAt
                      ? (0, O.jsxs)(`small`, {
                          children: [
                            ` · `,
                            n(`m01.dispute.until`).replace(
                              `{t}`,
                              M(L.disputeClosesAt),
                            ),
                          ],
                        })
                      : null,
                  ],
                })
            : L.disputeBlockedReason
              ? (0, O.jsx)(`small`, {
                  className: `aa-muted`,
                  children: formatReason(L.disputeBlockedReason),
                })
              : null,
      }),
    ],
  });
}
function F({ tier: e }) {
  let { t } = l();
  return (0, O.jsx)(`span`, {
    className: `rank-badge is-${e}`,
    title: t(`rank.${e}`),
    children: t(`rank.${e}`),
  });
}
var I = (0, D.lazy)(() =>
    a(
      () =>
        import(`./WinBurst-BgWhXm9k.js`).then((e) => ({ default: e.WinBurst })),
      __vite__mapDeps([0, 1, 2]),
    ),
  ),
  L = (0, O.jsx)(`svg`, {
    viewBox: `0 0 24 24`,
    "aria-hidden": !0,
    children: (0, O.jsx)(`path`, {
      fill: `currentColor`,
      d: `M5 3h14a2 2 0 0 1 2 2v3a4 4 0 0 1-3 3.87V13a5 5 0 0 1-4 4.9V20h3v2H7v-2h3v-2.1A5 5 0 0 1 6 13v-1.13A4 4 0 0 1 3 8V5a2 2 0 0 1 2-2Zm0 2v3a2 2 0 0 0 1 1.73V5H5Zm14 0h-1v4.73A2 2 0 0 0 19 8V5Z`,
    }),
  });
function R() {
  let { t: e } = l(),
    { matchId: t = `` } = r(),
    { toast: n, register: a } = d(),
    x = o(),
    [S, C] = (0, D.useState)(null),
    [w, T] = (0, D.useState)(``),
    [k, j] = (0, D.useState)(!1),
    [M, N] = (0, D.useState)(null),
    [R, z] = (0, D.useState)(!1),
    [B, V] = (0, D.useState)(() =>
      window.location.hash === `#points` ? `points` : `results`,
    ),
    H = c(),
    [query, setQuery] = D.useState(""),
    [sort, setSort] = D.useState("rank"),
    bn = /[\u0980-\u09ff]/.test(e("result.player")),
    txt = (en, bd) => (bn ? bd : en);
  ((0, D.useEffect)(() => {
    b().then((e) => j(e.igHighlights || e.igVictoryAutoPost));
  }, []),
    (0, D.useEffect)(() => {
      let n = !0;
      return (
        g(t)
          .then((e) => {
            n && C(e);
          })
          .catch((t) => {
            n && T(s(t) ? t.message : e(`result.notPosted`));
          }),
        () => {
          n = !1;
        }
      );
    }, [t, e]),
    (0, D.useEffect)(() => {
      if (!t) return;
      let e = !0;
      return (
        m(t)
          .then((t) => {
            e && N(t);
          })
          .catch(() => {
            e && N(null);
          }),
        () => {
          e = !1;
        }
      );
    }, [t]));
  async function U() {
    if (!R && t) {
      z(!0);
      try {
        await navigator.clipboard.writeText(window.location.href);
        let r = await p(t, `native`);
        (r?.balanceAfter != null &&
          x?.setBalance?.(Number(r.balanceAfter) || 0),
          N((e) => ({
            ...(e || {}),
            ...(r?.shareToEarn || {}),
            claimedForMatch: !0,
          })),
          n(
            r?.rewardAmount
              ? `${e(`result.shareEarnOk`)} +${r.rewardAmount} BAC`
              : e(`result.shareEarnOk`),
          ));
      } catch (t) {
        n(s(t) ? t.message : e(`result.shareEarnFail`));
      } finally {
        z(!1);
      }
    }
  }
  if (
    ((0, D.useEffect)(
      () =>
        a({
          quickJoin: () => n(e(`result.closed`)),
          copyRoom: () => n(e(`match.roomSoon`)),
          ready: () => n(e(`result.finished`)),
          leave: () => n(e(`result.finished`)),
          matchDetails: () => {
            window.location.assign(`/user/play/${t}/detail` + location.search);
          },
          openChat: () => n(e(`result.chatClosed`)),
          share: async () => {
            if (M?.enabled && !M.claimedForMatch) {
              await U();
              return;
            }
            (await navigator.clipboard.writeText(window.location.href),
              n(e(`match.linkCopied`)));
          },
          leaderboard: () => {
            document
              .getElementById(`result-table`)
              ?.scrollIntoView({ block: `start` });
          },
        }),
      [t, a, M, e, n],
    ),
    w)
  )
    return (0, O.jsx)(`main`, {
      className: `aa-page mr-page`,
      children: (0, O.jsxs)(`div`, {
        className: `aa-empty`,
        children: [
          (0, O.jsx)(`h2`, { className: `aa-empty-title`, children: w }),
          (0, O.jsx)(i, {
            className: `aa-btn aa-btn--primary aa-btn--pill`,
            to: `/user/play/${t}/detail` + location.search,
            children: e(`match.lobby`),
          }),
        ],
      }),
    });
  if (!S)
    return (0, O.jsxs)(`main`, {
      className: `aa-page mr-page`,
      "aria-busy": `true`,
      children: [
        (0, O.jsx)(`div`, { className: `aa-skel mr-skel` }),
        (0, O.jsx)(`div`, { className: `aa-skel mr-skel mr-skel--short` }),
      ],
    });
  let W = [...(S.participants || [])].sort(
      (e, t) => (e.placement || 99) - (t.placement || 99),
    ),
    G = W.find((e) => e.username === H?.username || (H?.id && e.id === H.id)),
    K = (e) =>
      (Number(e.winPrize) || 0) +
      (Number(e.bonus) || 0) +
      (Number(e.placePoint) || 0) +
      (Number(e.refund) || 0),
    q = !!(G && (G.status === `winner` || G.placement === 1 || K(G) > 0)),
    J = (e) => !!(G && e.id === G.id),
    Y = W.filter((e) => e.placement && e.placement <= 3).slice(0, 3),
    rest = W.filter((e) => !Y.includes(e)),
    term = query.trim().toLowerCase(),
    X = (term ? W : rest)
      .filter((row) =>
        String(row.username || "")
          .toLowerCase()
          .includes(term),
      )
      .sort((a, b) =>
        sort === "kills"
          ? b.kills - a.kills
          : sort === "prize"
            ? K(b) - K(a)
            : 0,
      ),
    Z = (e) => Y.find((t) => t.placement === e),
    ee = [Z(2), Z(1), Z(3)],
    Q = W.reduce((e, t) => e + K(t), 0),
    te = (t) =>
      t.status === `winner`
        ? e(`result.winner`)
        : t.status === `lose`
          ? e(`result.lose`)
          : t.status || ``,
    $ =
      k || M?.enabled
        ? (0, O.jsxs)(`div`, {
            className: `mr-share`,
            children: [
              k
                ? (0, O.jsx)(`button`, {
                    className: `aa-btn aa-btn--primary aa-btn--pill`,
                    type: `button`,
                    onClick: async () => {
                      let r = G ? K(G) : 0;
                      try {
                        (await u(
                          `Won ${r} BAC 🏆 from “${S.matchName}”. #victory`,
                          {
                            postType: `match_result`,
                            entityId: t,
                            gameTag: (S.gameName || ``)
                              .toLowerCase()
                              .replace(/\s+/g, ``),
                            title: `Won ${r} BAC`,
                          },
                        ),
                          n(e(`result.shared`)));
                      } catch (t) {
                        n(s(t) ? t.message : e(`result.shareFail`));
                      }
                    },
                    children: e(`result.share`),
                  })
                : null,
              M?.enabled
                ? (0, O.jsx)(`button`, {
                    className: `aa-btn aa-btn--gold aa-btn--pill`,
                    type: `button`,
                    disabled: R || !!M.claimedForMatch,
                    onClick: () => void U(),
                    children: [
                      shareIcon,
                      M.claimedForMatch
                        ? e(`result.shareEarnDone`)
                        : R
                          ? e(`result.shareEarnBusy`)
                          : `${e(`result.shareEarn`)} (+${M.bacAmount ?? 0} BAC)`,
                    ],
                  })
                : null,
            ],
          })
        : null;
  return (0, O.jsxs)(`main`, {
    className: `aa-page mr-page`,
    children: [
      (0, O.jsxs)(i, {
        className: `aa-btn aa-btn--ghost aa-btn--pill aa-btn--sm mr-back`,
        to: `/user/play/${t}/detail` + location.search,
        children: [
          (0, O.jsx)(`svg`, {
            viewBox: `0 0 24 24`,
            "aria-hidden": !0,
            children: (0, O.jsx)(`path`, {
              fill: `currentColor`,
              d: `M11 5l-7 7 7 7 1.4-1.4L7.8 13H20v-2H7.8l4.6-4.6L11 5Z`,
            }),
          }),
          e(`result.back`),
        ],
      }),
      (0, O.jsxs)(`header`, {
        className: `aa-head mr-head aa-rise`,
        children: [
          (0, O.jsxs)(`div`, {
            className: `aa-grow`,
            children: [
              (0, O.jsxs)(`p`, {
                className: `aa-eyebrow`,
                children: [L, e(`result.eyebrow`)],
              }),
              (0, O.jsx)(`h1`, { className: `aa-h1`, children: S.matchName }),
              (0, O.jsxs)(`p`, {
                className: `aa-lead`,
                children: [
                  S.gameName,
                  ` · `,
                  S.map || e(`match.mapTbd`),
                  ` · `,
                  _(S.matchSchedule),
                ],
              }),
            ],
          }),
          (0, O.jsxs)(`div`, {
            className: `aa-head-actions mr-head-chips`,
            children: [
              (0, O.jsxs)(`span`, {
                className: `aa-chip`,
                children: [
                  (0, O.jsx)(`b`, { className: `aa-num`, children: W.length }),
                  ` `,
                  W.length !== 1 && e("result.player") === "Player" ? "Players" : e("result.player"),
                ],
              }),
              Q > 0
                ? (0, O.jsx)(`span`, {
                    className: `aa-chip mr-chip--gold`,
                    children: (0, O.jsx)(y, { value: Q, size: 15 }),
                  })
                : null,
              (0, O.jsx)(i, {
                className: `aa-btn aa-btn--ghost aa-btn--pill aa-btn--sm`,
                to: v({
                  linkedType: `match`,
                  linkedId: t,
                  category: `tournament`,
                }),
                children: e(`m18.entry.reportMatch`),
              }),
            ],
          }),
        ],
      }),
      q
        ? (0, O.jsx)(D.Suspense, {
            fallback: null,
            children: (0, O.jsx)(I, { on: !0 }),
          })
        : null,
      G
        ? (0, O.jsxs)("section", {
            style: {
              "--match-art": /^\/covers\/maps\/[a-z0-9_-]+\.webp$/i.test(
                S.banner,
              )
                ? 'url("' + S.banner + '")'
                : "none",
            },
            className: `aa-card aa-card--violet mr-mine aa-rise-2${q ? ` is-won` : ``}`,
            children: [
              (0, O.jsxs)(`div`, {
                className: "mr-mine-place",
                children: [
                  G.placement >= 1 && G.placement <= 3
                    ? el(
                        "span",
                        { className: "place-medal", "aria-hidden": true },
                        ["", "🥇", "🥈", "🥉"][G.placement],
                      )
                    : null,
                  (0, O.jsx)(`span`, {
                    className: `mr-mine-lbl`,
                    children: e(`result.place`),
                  }),
                  (0, O.jsxs)(`span`, {
                    className: `mr-mine-val`,
                    children: [
                      (0, O.jsx)(`small`, { children: `#` }),
                      G.placement ?? `—`,
                    ],
                  }),
                  G.placement ? (0, O.jsx)(F, { tier: E(G.placement) }) : null,
                ],
              }),
              (0, O.jsxs)(`div`, {
                className: `mr-mine-body`,
                children: [
                  (0, O.jsxs)(`div`, {
                    className: `mr-mine-user`,
                    children: [
                      (0, O.jsx)(f, {
                        src: G.avatar,
                        name: G.username,
                        size: 60,
                        className: `mr-mine-avatar`,
                      }),
                      (0, O.jsxs)(`div`, {
                        children: [
                          (0, O.jsx)(`b`, { children: G.username }),
                          (0, O.jsx)(`span`, {
                            className: `aa-badge ${q ? `aa-badge--gold` : `mr-badge--ghost`}`,
                            children: te(G),
                          }),
                        ],
                      }),
                    ],
                  }),
                  (0, O.jsxs)(`div`, {
                    className: "mr-mine-stats",
                    children: [
                      el(
                        "span",
                        { key: "players" },
                        el("small", null, txt("Players", "খেলোয়াড়")),
                        el("b", null, W.length),
                      ),
                      (0, O.jsxs)(`span`, {
                        children: [
                          (0, O.jsx)(`small`, { children: e(`result.kills`) }),
                          (0, O.jsx)(`b`, {
                            className: `aa-num`,
                            children: (0, O.jsx)(h, {
                              value: Number(G.kills ?? 0),
                              module: `tournaments`,
                            }),
                          }),
                        ],
                      }),
                      (0, O.jsxs)(`span`, {
                        children: [
                          (0, O.jsx)(`small`, { children: e(`result.prize`) }),
                          (0, O.jsx)(`b`, {
                            children: (0, O.jsx)(y, { value: K(G), size: 18 }),
                          }),
                        ],
                      }),
                    ],
                  }),
                ],
              }),
              $
                ? (0, O.jsx)(`div`, { className: `mr-mine-side`, children: $ })
                : null,
            ],
          })
        : $,
      H ? (0, O.jsx)(P, { matchId: t, onToast: n }) : null,
      (0, O.jsxs)(`div`, {
        className: `aa-pills mr-tabs`,
        role: `tablist`,
        "aria-label": e(`result.eyebrow`),
        children: [
          (0, O.jsx)(`button`, {
            type: `button`,
            role: `tab`,
            "aria-selected": B === `results`,
            className: `aa-pill${B === `results` ? ` is-active` : ``}`,
            onClick: () => V(`results`),
            children: e(`match.results`),
          }),
          (0, O.jsx)(`button`, {
            type: `button`,
            role: `tab`,
            "aria-selected": B === `points`,
            className: `aa-pill${B === `points` ? ` is-active` : ``}`,
            onClick: () => V(`points`),
            children: e(`m01.pts.title`),
          }),
        ],
      }),
      B === `points`
        ? (0, O.jsx)(A, { matchId: t, meId: H?.id ? String(H.id) : void 0 })
        : null,
      B === `results` && Y.length > 0
        ? (0, O.jsxs)(`section`, {
            className: `mr-podium-wrap aa-rise-3`,
            "aria-label": e(`result.winner`),
            children: [
              (0, O.jsxs)(`div`, {
                className: `aa-section-head`,
                children: [
                  (0, O.jsx)(`h2`, {
                    className: `aa-h2 aa-h2--swoosh`,
                    children: txt("Top 3", "সেরা ৩"),
                  }),
                  (0, O.jsx)(`span`, {
                    className: `aa-kicker`,
                    children: null,
                  }),
                ],
              }),
              (0, O.jsx)(`div`, {
                className: `mr-podium`,
                children: ee.map((t, n) => {
                  let r = [2, 1, 3][n];
                  return t
                    ? (0, O.jsxs)(
                        `article`,
                        {
                          className: `mr-pod is-${r}${J(t) ? ` is-mine` : ``}`,
                          children: [
                            (0, O.jsx)(`span`, {
                              className: "mr-pod-place aa-num",
                              children: r,
                            }),
                            r === 1 ? crown : null,
                            (0, O.jsx)(f, {
                              src: t.avatar,
                              name: t.username,
                              size: r === 1 ? 72 : 56,
                              className: `mr-pod-avatar`,
                            }),
                            (0, O.jsx)(`b`, {
                              className: `mr-pod-name`,
                              title: t.username,
                              children: t.username?.replace(
                                /([a-z])([A-Z])/g,
                                "$1\u200b$2",
                              ),
                            }),
                            (0, O.jsxs)(`span`, {
                              className: `mr-pod-tags`,
                              children: [
                                t.placement
                                  ? (0, O.jsx)(F, { tier: E(t.placement) })
                                  : null,
                                J(t)
                                  ? (0, O.jsx)(`span`, {
                                      className: `aa-badge aa-badge--solid`,
                                      children: e(`match.you`),
                                    })
                                  : null,
                              ],
                            }),
                            (0, O.jsxs)(`span`, {
                              className: `mr-pod-stats`,
                              children: [
                                (0, O.jsxs)(`span`, {
                                  children: [
                                    (0, O.jsx)(`small`, {
                                      children: e(`result.kills`),
                                    }),
                                    (0, O.jsx)(`b`, {
                                      className: `aa-num`,
                                      children: t.kills ?? 0,
                                    }),
                                  ],
                                }),
                                (0, O.jsxs)(`span`, {
                                  children: [
                                    (0, O.jsx)(`small`, {
                                      children: e(`result.prize`),
                                    }),
                                    (0, O.jsx)(`b`, {
                                      children: (0, O.jsx)(y, {
                                        value: K(t),
                                        size: 15,
                                      }),
                                    }),
                                  ],
                                }),
                              ],
                            }),
                          ],
                        },
                        t.id,
                      )
                    : (0, O.jsx)(
                        `div`,
                        {
                          className: `mr-pod mr-pod--empty is-${r}`,
                          "aria-hidden": !0,
                        },
                        `empty-${r}`,
                      );
                }),
              }),
            ],
          })
        : null,
      (0, O.jsx)(`section`, {
        id: `result-table`,
        className: `mr-table-wrap`,
        hidden: B !== `results`,
        children:
          W.length === 0
            ? (0, O.jsxs)(`div`, {
                className: `aa-empty`,
                children: [
                  (0, O.jsx)(`span`, {
                    className: `aa-empty-art`,
                    "aria-hidden": !0,
                    children: L,
                  }),
                  (0, O.jsx)(`h2`, {
                    className: `aa-empty-title`,
                    children: e(`result.pending`),
                  }),
                  (0, O.jsx)(`p`, {
                    className: `aa-empty-text`,
                    children: e(`result.pendingLead`),
                  }),
                ],
              })
            : rest.length > 0
              ? (0, O.jsxs)(O.Fragment, {
                  children: [
                    el(
                      "div",
                      { className: "result-tools" },
                      el(
                        "div",
                        null,
                        el(
                          "h2",
                          { className: "aa-h2" },
                          txt("Match Standings", "ম্যাচের ফলাফল"),
                        ),
                        el(
                          "small",
                          { "aria-live": "polite" },
                          term
                            ? X.length + txt(X.length === 1 ? " player found" : " players found", " জন পাওয়া গেছে")
                            : rest.length +
                                txt(" remaining players", " জন বাকি"),
                        ),
                      ),
                      el(
                        "label",
                        null,
                        icon(
                          "M17 17l5 5M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0",
                          "search-mark",
                        ),
                        el("input", {
                          type: "search",
                          placeholder: txt("Find a player", "খেলোয়াড় খুঁজুন"),
                          "aria-label": txt("Find a player", "খেলোয়াড় খুঁজুন"),
                          value: query,
                          onChange: (event) => setQuery(event.target.value),
                        }),
                      ),
                      el(
                        "select",
                        {
                          "aria-label": txt("Sort by", "সাজান"),
                          value: sort,
                          onChange: (event) => setSort(event.target.value),
                        },
                        el("option", { value: "rank" }, txt("Rank", "র‍্যাঙ্ক")),
                        el(
                          "option",
                          { value: "kills" },
                          e("result.kills") + " ↓",
                        ),
                        el(
                          "option",
                          { value: "prize" },
                          e("result.prize") + " ↓",
                        ),
                      ),
                    ),
                    X.length === 0
                      ? el(
                          "p",
                          { role: "status" },
                          txt("No players found", "কোনো খেলোয়াড় পাওয়া যায়নি"),
                        )
                      : (0, O.jsx)(`div`, {
                          className: `aa-table-wrap`,
                          children: (0, O.jsxs)(`table`, {
                            className: `aa-table mr-table`,
                            children: [
                              (0, O.jsx)(`thead`, {
                                children: (0, O.jsxs)(`tr`, {
                                  children: [
                                    (0, O.jsx)(`th`, {
                                      className: `mr-col-rank`,
                                      children: `#`,
                                    }),
                                    (0, O.jsx)(`th`, {
                                      children: e(`result.player`),
                                    }),
                                    (0, O.jsx)(`th`, {
                                      className: `mr-col-num`,
                                      children: e(`result.kills`),
                                    }),
                                    (0, O.jsx)(`th`, {
                                      className: `mr-col-prize`,
                                      children: e(`result.prize`),
                                    }),
                                  ],
                                }),
                              }),
                              (0, O.jsx)(`tbody`, {
                                children: X.map((t, n) =>
                                  (0, O.jsxs)(
                                    `tr`,
                                    {
                                      className: `mr-row${J(t) ? ` is-mine` : ``}${t.status === `winner` ? ` is-winner` : ``}`,
                                      style: {
                                        animationDelay: `${Math.min(n, 12) * 40}ms`,
                                      },
                                      children: [
                                        (0, O.jsx)(`td`, {
                                          className: `mr-col-rank`,
                                          children: (0, O.jsx)(`span`, {
                                            className: `mr-rank aa-num`,
                                            children: t.placement ?? `—`,
                                          }),
                                        }),
                                        (0, O.jsx)(`td`, {
                                          children: (0, O.jsxs)(`span`, {
                                            className: `mr-user`,
                                            children: [
                                              (0, O.jsx)(f, {
                                                src: t.avatar,
                                                name: t.username,
                                                size: 34,
                                                className: `mr-user-avatar`,
                                              }),
                                              (0, O.jsxs)(`span`, {
                                                className: `mr-user-name`,
                                                children: [
                                                  (0, O.jsx)(`b`, {
                                                    children: t.username,
                                                  }),
                                                  (0, O.jsx)(`small`, {
                                                    className: `mr-status is-${(t.status || `lose`).toLowerCase()}`,
                                                    children:
                                                      t.status === "lose" &&
                                                      te(t).toLowerCase() ===
                                                        "lose"
                                                        ? "Lost"
                                                        : te(t),
                                                  }),
                                                ],
                                              }),
                                              t.placement
                                                ? (0, O.jsx)(F, {
                                                    tier: E(t.placement),
                                                  })
                                                : null,
                                              J(t)
                                                ? (0, O.jsx)(`span`, {
                                                    className: `aa-badge aa-badge--solid`,
                                                    children: e(`match.you`),
                                                  })
                                                : null,
                                            ],
                                          }),
                                        }),
                                        (0, O.jsx)(`td`, {
                                          className: `mr-col-num aa-num`,
                                          children: t.kills ?? 0,
                                        }),
                                        (0, O.jsx)(`td`, {
                                          className: "mr-col-prize",
                                          children: K(t)
                                            ? (0, O.jsx)(y, {
                                                value: K(t),
                                                size: 15,
                                              })
                                            : el(
                                                "span",
                                                { className: "result-zero" },
                                                "0",
                                              ),
                                        }),
                                      ],
                                    },
                                    t.id,
                                  ),
                                ),
                              }),
                            ],
                          }),
                        }),
                  ],
                })
              : null,
      }),
    ],
  });
}
export { R as MatchResultPage };
