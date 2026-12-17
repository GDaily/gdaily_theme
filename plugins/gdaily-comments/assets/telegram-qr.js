/* QRCode.js is vendored locally so login tokens stay on this site. */
const target = document.getElementById("telegram-qr");
new QRCode(target, {
    text: target.dataset.link,
    width: 240,
    height: 240,
    correctLevel: QRCode.CorrectLevel.M
});
const form = document.getElementById("qr-finish");
const status = document.getElementById("qr-status");
const expires = Date.now() + 300000;
let failures = 0;

async function poll() {
    if (Date.now() >= expires) {
        status.textContent = "QR Code 已過期，請返回留言重新開啟。";
        return;
    }
    const url = new URL(form.getAttribute("action"), window.location.href);
    url.searchParams.set("action", "gdaily_telegram_qr_status");
    url.searchParams.set("token", form.elements.token.value);
    try {
        const response = await fetch(url, { credentials: "same-origin", cache: "no-store" });
        if (!response.ok) {
            status.textContent = "登入驗證已失效，請返回留言重新開啟。";
            return;
        }
        const data = await response.json();
        failures = 0;
        if (data.approved) {
            status.textContent = "已確認，正在登入…";
            form.submit();
            return;
        }
    } catch {
        failures++;
        status.textContent = "連線中斷，正在重試…";
        if (failures >= 5) {
            status.textContent = "連線失敗，請返回留言重新開啟。";
            return;
        }
    }
    setTimeout(poll, 2500);
}
setTimeout(poll, 2500);
