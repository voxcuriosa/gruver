chrome.runtime.onMessage.addListener((msg, sender, sendResponse) => {
  if (!msg) return;
  if (msg.type === "getXsrfToken") {
    const url = (sender && sender.tab && sender.tab.url) || msg.url;
    chrome.cookies.get({ url, name: "XSRF-TOKEN" }, (cookie) => {
      sendResponse({ token: cookie ? cookie.value : "" });
    });
    return true;
  }
  if (msg.type === "fetchBridge") {
    fetch(`http://127.0.0.1:8765${msg.path}`, {
      method: msg.method || "GET",
      headers: msg.headers || undefined,
      body: msg.body || undefined,
    })
      .then(async (r) => {
        const text = await r.text();
        sendResponse({ ok: r.ok, status: r.status, text });
      })
      .catch((e) => sendResponse({ ok: false, error: e.message }));
    return true;
  }
  if (msg.type !== "autoCalendarSyncDone") return;
  const toOutlook = msg.toOutlook ?? 0;
  const toInschool = msg.toInschool ?? 0;

  chrome.action.setBadgeText({ text: "✓" });
  chrome.action.setBadgeBackgroundColor({ color: "#059669" });

  chrome.notifications.create({
    type: "basic",
    iconUrl: "icon128.png",
    title: "InSchool Kalender Sync",
    message: `Automatisk synk ferdig: ${toOutlook} til Outlook, ${toInschool} til InSchool.`,
  });
});
