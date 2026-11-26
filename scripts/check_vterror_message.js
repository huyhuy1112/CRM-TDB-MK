/*
 * Test: buildAjaxErrorPayload + VtError.toString phải trả về message thật
 * (không phải chữ "VtError" trống).
 * Chạy: node scripts/test_vterror_message.js
 */
const fs = require("fs");
const path = require("path");

const root = path.join(__dirname, "..");
const helperSrc = fs.readFileSync(
  path.join(root, "layouts/v7/resources/helper.js"),
  "utf8"
);
const appSrc = fs.readFileSync(
  path.join(root, "layouts/v7/resources/application.js"),
  "utf8"
);

// --- Trích phần VtError từ helper.js ---
const vtStart = helperSrc.indexOf("function VtError(params)");
const vtEnd = helperSrc.indexOf("VtError.prototype.toString");
const vtTailEnd = helperSrc.indexOf(";", helperSrc.indexOf("};", vtEnd)) + 1;
const vtCode = helperSrc.slice(vtStart, vtTailEnd);

// --- Trích buildAjaxErrorPayload từ application.js ---
const bStart = appSrc.indexOf("function buildAjaxErrorPayload(");
const bEnd = appSrc.indexOf("\n\tfunction Request()");
const bCode = appSrc.slice(bStart, bEnd);

const app = { vtranslate: (k) => k };
// eslint-disable-next-line no-new-func
const factory = new Function("app", vtCode + "\n" + bCode + "\nreturn { VtError: VtError, buildAjaxErrorPayload: buildAjaxErrorPayload };");
const { VtError, buildAjaxErrorPayload } = factory(app);

function assert(cond, msg) {
  if (!cond) {
    console.error("FAIL:", msg);
    process.exit(1);
  }
  console.log("OK  -", msg);
}

// 1. HTTP 500 với body rỗng → message có ý nghĩa, không phải "VtError"
let payload = buildAjaxErrorPayload({ status: 500, responseText: "" }, "Internal Server Error");
assert(payload.message === "Internal Server Error", "500 rỗng → dùng err: " + payload.message);

// 2. HTTP 500 với JSON error.message
payload = buildAjaxErrorPayload(
  { status: 500, responseText: JSON.stringify({ success: false, error: { message: "Maximum execution time exceeded" } }) },
  "error"
);
assert(
  payload.message === "Maximum execution time exceeded",
  "JSON error.message → " + payload.message
);

// 3. HTTP 500 với HTML fatal error
payload = buildAjaxErrorPayload(
  { status: 500, responseText: "<b>Fatal error</b>: Allowed memory size exhausted" },
  "error"
);
assert(
  payload.message.indexOf("Allowed memory size exhausted") !== -1,
  "HTML fatal → " + payload.message
);

// 4. VtError cũ (message rỗng) → toString phải ra message thật
const e1 = new VtError({ title: "Lỗi", message: "Sai cấu trúc dữ liệu" });
assert(String(e1) === "Sai cấu trúc dữ liệu", "VtError.toString → " + String(e1));

// 5. VtError không có message → vẫn phải có chữ dễ hiểu, không phải rỗng
const e2 = new VtError({});
assert(e2.message === "" && String(e2) === "VtError", "VtError rỗng → fallback 'VtError'");

// 6. VtError với params là chuỗi (cách gọi cũ) không được ném lỗi
const e3 = new VtError("Internal Server Error");
assert(e3.message === "" && e3.title === "JS_ERROR", "VtError(string) không throw");

console.log("\nAll tests passed.");
