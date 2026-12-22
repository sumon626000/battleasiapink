import { t as createIcon } from "./createLucideIcon-COL_0AUP.js";

const scale = {
  name: "scale",
  size: 24,
  node: [
    ["path", { d: "M12 3v18", key: "stem" }],
    ["path", { d: "m19 8 3 3a4 4 0 0 1-8 0l3-3V7", key: "right-pan" }],
    ["path", { d: "M3 7h1a17 17 0 0 0 8-2 17 17 0 0 0 8 2h1", key: "beam" }],
    ["path", { d: "m5 8 3 3a4 4 0 0 1-8 0l3-3V7", key: "left-pan" }],
    ["path", { d: "M7 21h10", key: "base" }]
  ]
};

scale.node;
const icon = createIcon(scale);
export { icon as t };
