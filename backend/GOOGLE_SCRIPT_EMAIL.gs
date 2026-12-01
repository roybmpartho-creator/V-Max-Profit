// Google Apps Script — Free HTTPS Gmail OTP Relay for V-Max Profit
// Paste this into https://script.google.com -> Deploy -> Web app (Execute as: Me, Who has access: Anyone)
// Copy the Web app URL into Render Environment as GOOGLE_SCRIPT_MAIL_URL

function doPost(e) {
  try {
    var payload = JSON.parse(e.postData.contents);
    GmailApp.sendEmail(
      payload.to,
      payload.subject || 'V-Max Profit Verification Code',
      payload.text || 'Your verification code is inside.',
      {
        name: 'V-Max Profit Security',
        htmlBody: payload.html || payload.text
      }
    );
    return ContentService
      .createTextOutput(JSON.stringify({ ok: true }))
      .setMimeType(ContentService.MimeType.JSON);
  } catch (err) {
    return ContentService
      .createTextOutput(JSON.stringify({ ok: false, error: err.message }))
      .setMimeType(ContentService.MimeType.JSON);
  }
}
