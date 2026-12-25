const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

// Only use the private log belonging to the isolated browser test server.
module.exports = async function verifyRegistration(page, base, email) {
  assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));
  const log = process.env.MASROFY_TEST_LOG;
  assert(log && path.isAbsolute(log), 'Set MASROFY_TEST_LOG to the isolated server mail log.');
  await page.waitForURL(base + '/verify-email');
  const content = fs.readFileSync(log, 'utf8').replace(/=\r?\n/g, '').replace(/=3D/g, '=');
  const marker = 'To: ' + email;
  const at = content.lastIndexOf(marker);
  assert(at !== -1, 'No verification mail found for the test account.');
  const nextMessage = content.indexOf('\nTo: ', at + marker.length);
  const message = content.slice(at, nextMessage === -1 ? undefined : nextMessage);
  const link = message.match(/http:\/\/127\.0\.0\.1:\d+\/verify-email\/\d+\/[a-f0-9]+\?expires=\d+&signature=[a-f0-9]+/);
  assert(link && link[0].startsWith(base + '/'), 'Expected a signed verification URL at the test origin.');
  const response = await page.goto(link[0]);
  assert(response.status() === 200, 'Email verification did not redirect to an application page.');
};
