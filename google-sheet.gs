// Google Apps Script: in your sheet open Extensions → Apps Script, paste this code,
// set SECRET (same as sheet_secret in config.php), Deploy → Web app,
// "Execute as: Me", "Who has access: Anyone". Put the web app URL into sheet_url.
var SECRET = 'change-me';
function doPost(e) {
  var d = JSON.parse(e.postData.contents);
  if (d.secret !== SECRET) return ContentService.createTextOutput('forbidden');
  var ss = SpreadsheetApp.getActiveSpreadsheet();
  var sh = ss.getSheetByName('Leads') || ss.insertSheet('Leads');
  if (sh.getLastRow() === 0) sh.appendRow(['Date', 'Status', 'Name', 'Telegram', 'Contact', 'Service', 'Task', 'Budget', 'Timing', 'Source', 'chat_id']);
  sh.appendRow([d.date, 'New', d.name, d.username ? '@' + d.username : '', d.contact, d.service, d.task, d.budget, d.timing, d.source, d.chat_id]);
  return ContentService.createTextOutput('ok');
}
