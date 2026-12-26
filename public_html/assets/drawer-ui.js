export function DrawerMode({ react, bn }) {
  const h = react.createElement,
    root = document.documentElement;
  const read = () => root.dataset.theme === "dark";
  const [dark, update] = react.useState(read);
  react.useEffect(() => {
    const observer = new MutationObserver(() => update(read()));
    observer.observe(root, {
      attributes: true,
      attributeFilter: ["data-theme"],
    });
    return () => observer.disconnect();
  }, []);
  return h(
    "button",
    {
      type: "button",
      className: "drawer-mode",
      role: "switch",
      "aria-checked": dark,
      onClick: () => document.getElementById("ba-display-mode")?.click(),
    },
    h(
      "svg",
      {
        width: 20,
        height: 20,
        viewBox: "0 0 24 24",
        stroke: "currentColor",
        strokeWidth: 2,
        fill: "none",
        "aria-hidden": true,
      },
      h("path", { d: "M21 13A9 9 0 1 1 11 3a7 7 0 0 0 10 10Z" }),
    ),
    bn ? "ডার্ক মোড" : "Dark mode",
    h("i", { "aria-hidden": true }),
  );
}
export function DrawerBalance({ react, balance, level }) {
  const h = react.createElement;
  return h(
    "small",
    { className: "drawer-coins" },
    Number(level) > 0 ? "Lv. " + level : null,
    h("img", { src: "/assets/bac-coin.webp?v=13", alt: "", width: 17, height: 17 }),
    Number(balance || 0).toLocaleString() + " BAC",
  );
}
