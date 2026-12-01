/**
 * V-Max Profit — Full-Stack Website Server (Hostinger Node.js / VPS / Cloud Ready)
 */

require('dotenv').config();
const dns = require('dns');
if (typeof dns.setDefaultResultOrder === 'function') {
  dns.setDefaultResultOrder('ipv4first');
}
const fs = require('fs');
const path = require('path');
const express = require('express');
const cors = require('cors');
const crypto = require('crypto');
const axios = require('axios');
const nodemailer = require('nodemailer');
const jwt = require('jsonwebtoken');
const bcrypt = require('bcryptjs');

const app = express();
const PORT = process.env.PORT || 3000;
const JWT_SECRET = process.env.JWT_SECRET || 'vmax_profit_jwt_secret_2026';

// Official BEP20 USDT Treasury & Token Constants
const OFFICIAL_DEPOSIT_WALLET = '0xe59dca55642127ebac2fb92c1f0cffdfdccdd840';
const BSC_USDT_CONTRACT = '0x55d398326f99059ff775485246999027b3197955';
const TRANSFER_TOPIC = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';
const BSC_RPC_URLS = [
  'https://bsc-dataseed.binance.org/',
  'https://bsc-dataseed.bnbchain.org/',
  'https://bsc-dataseed1.defibit.io/',
  'https://bsc-dataseed1.ninicoin.io/',
  'https://bsc-rpc.publicnode.com'
];

// Master Admin Config (Server-Side Only — Never Exposed Publicly)
const MASTER_ADMIN_EMAIL = (process.env.ADMIN_EMAIL || 'roybmpartho@gmail.com').trim().toLowerCase();
const MASTER_ADMIN_PASS = process.env.ADMIN_PASSWORD || 'Bmpartho@25';

// Middleware
app.use(cors());
app.use(express.json({ limit: '2mb' }));

// Persistent File Store
const DATA_DIR = path.join(__dirname, 'data');
const DATA_FILE = path.join(DATA_DIR, 'store.json');
const PUBLIC_DIR = path.join(__dirname, 'public');

const DEFAULT_SHARE_LEVELS = [
  { level: 1, name: 'V-Max Share Level 1', investmentPrice: 15, dailyProfit: 3.0, holdingDays: 180 },
  { level: 2, name: 'V-Max Share Level 2', investmentPrice: 30, dailyProfit: 6.0, holdingDays: 180 },
  { level: 3, name: 'V-Max Share Level 3', investmentPrice: 60, dailyProfit: 12.0, holdingDays: 180 },
  { level: 4, name: 'V-Max Share Level 4', investmentPrice: 120, dailyProfit: 24.0, holdingDays: 180 },
  { level: 5, name: 'V-Max Share Level 5', investmentPrice: 240, dailyProfit: 48.0, holdingDays: 180 },
  { level: 6, name: 'V-Max Share Level 6', investmentPrice: 480, dailyProfit: 96.0, holdingDays: 180 },
  { level: 7, name: 'V-Max Share Level 7', investmentPrice: 960, dailyProfit: 192.0, holdingDays: 180 },
  { level: 8, name: 'V-Max Share Level 8', investmentPrice: 1920, dailyProfit: 384.0, holdingDays: 180 },
  { level: 9, name: 'V-Max Share Level 9', investmentPrice: 3840, dailyProfit: 768.0, holdingDays: 180 },
  { level: 10, name: 'V-Max Share Level 10', investmentPrice: 7680, dailyProfit: 1536.0, holdingDays: 180 },
  { level: 11, name: 'V-Max Share Level 11', investmentPrice: 10000, dailyProfit: 2000.0, holdingDays: 180 },
  { level: 12, name: 'V-Max Share Level 12', investmentPrice: 50000, dailyProfit: 10000.0, holdingDays: 180 }
];

const users = new Map();
const pendingRegistrations = new Map();
const usedCaptchaNonces = new Set();
const transactions = [];
const usedTxHashes = new Set();
const spinHistory = [];
const holdings = [];
let shareLevels = DEFAULT_SHARE_LEVELS.map(l => ({ ...l }));

function ensureDirectories() {
  if (!fs.existsSync(DATA_DIR)) fs.mkdirSync(DATA_DIR, { recursive: true });
  if (!fs.existsSync(PUBLIC_DIR)) fs.mkdirSync(PUBLIC_DIR, { recursive: true });
}

function saveStore() {
  try {
    ensureDirectories();
    const now = Date.now();
    for (const [k, v] of pendingRegistrations.entries()) {
      if (!v || v.expiresAt <= now) pendingRegistrations.delete(k);
    }
    const payload = {
      users: Array.from(users.values()),
      pendingRegistrations: Array.from(pendingRegistrations.values()),
      transactions: transactions.slice(-1500),
      usedTxHashes: Array.from(usedTxHashes),
      spinHistory: spinHistory.slice(-500),
      holdings: holdings.slice(-1000),
      shareLevels
    };
    fs.writeFileSync(DATA_FILE, JSON.stringify(payload, null, 2), 'utf8');
  } catch (err) {
    console.error('[Store Save Error]', err.message);
  }
}

function loadStore() {
  ensureDirectories();
  try {
    if (fs.existsSync(DATA_FILE)) {
      const raw = JSON.parse(fs.readFileSync(DATA_FILE, 'utf8'));
      if (Array.isArray(raw.users)) {
        for (const u of raw.users) {
          if (u && u.email) users.set(u.email.toLowerCase(), u);
        }
      }
      if (Array.isArray(raw.pendingRegistrations)) {
        const now = Date.now();
        for (const p of raw.pendingRegistrations) {
          if (p && p.email && p.expiresAt > now) {
            pendingRegistrations.set(p.email.toLowerCase(), p);
          }
        }
      }
      if (Array.isArray(raw.transactions)) transactions.push(...raw.transactions);
      if (Array.isArray(raw.usedTxHashes)) {
        for (const h of raw.usedTxHashes) usedTxHashes.add(String(h).toLowerCase());
      }
      if (Array.isArray(raw.spinHistory)) spinHistory.push(...raw.spinHistory);
      if (Array.isArray(raw.holdings)) holdings.push(...raw.holdings);
      if (Array.isArray(raw.shareLevels) && raw.shareLevels.length === DEFAULT_SHARE_LEVELS.length) {
        shareLevels = raw.shareLevels;
      }
    }
  } catch (err) {
    console.error('[Store Load Error]', err.message);
  }

  // Ensure Master Admin Account Exists
  if (!users.has(MASTER_ADMIN_EMAIL)) {
    users.set(MASTER_ADMIN_EMAIL, {
      id: 'ADMIN-PARTHO',
      fullName: 'Master Administrator',
      email: MASTER_ADMIN_EMAIL,
      passwordHash: bcrypt.hashSync(MASTER_ADMIN_PASS, 10),
      country: 'United States',
      availableBalance: 50000.0,
      holdingBalance: 0.0,
      bonusBalance: 0.0,
      tier100Spins: 0,
      tier1000Spins: 0,
      totalSpinWinnings: 0.0,
      isEmailVerified: true,
      role: 'ADMIN',
      isBanned: false,
      referralCode: 'VMAX-PARTHO',
      referredBy: null,
      createdAt: new Date().toISOString()
    });
  }

  saveStore();
}

loadStore();

// Email OTP Sender (Hostinger SMTP / Gmail SMTP / HTTPS Relays)
const emailHost = (process.env.EMAIL_HOST || 'smtp.gmail.com').trim();
const emailUser = (process.env.EMAIL_USER || '').trim();
const emailPass = (process.env.EMAIL_PASS || '').replace(/\s+/g, '');
const googleScriptUrl = (process.env.GOOGLE_SCRIPT_MAIL_URL || '').trim();
const brevoApiKey = (process.env.BREVO_API_KEY || '').trim();
const resendApiKey = (process.env.RESEND_API_KEY || '').trim();

function createSmtpTransporter(port) {
  return nodemailer.createTransport({
    host: emailHost,
    port,
    secure: port === 465,
    family: 4,
    auth: {
      user: emailUser,
      pass: emailPass
    },
    connectionTimeout: 10000,
    greetingTimeout: 10000,
    socketTimeout: 12000
  });
}

function escapeHtml(str) {
  return String(str || '').replace(/[&<>"']/g, ch => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;'
  }[ch]));
}

function buildOtpEmailHtml(fullName, otpCode) {
  const safeName = escapeHtml((fullName || '').trim() || 'Member');
  const safeOtp = escapeHtml(otpCode);
  const spacedOtp = safeOtp.split('').join(' ');

  return `
    <div style="margin:0;padding:24px 12px;background-color:#060A15;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;">
      <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:480px;margin:0 auto;background-color:#0E1730;border-radius:16px;border:1px solid #1E293B;overflow:hidden;">
        <tr>
          <td style="padding:28px 24px 22px 24px;">
            <table role="presentation" cellpadding="0" cellspacing="0" style="margin-bottom:22px;">
              <tr>
                <td style="vertical-align:middle;padding-right:10px;">
                  <div style="width:28px;height:28px;border-radius:999px;background-color:#00B8FF;color:#FFFFFF;font-size:16px;font-weight:900;line-height:28px;text-align:center;">&#10003;</div>
                </td>
                <td style="vertical-align:middle;">
                  <div style="display:inline-block;padding:5px 12px;border-radius:4px;background:linear-gradient(90deg,#1E293B 0%,#0284C7 55%,#7C3AED 100%);background-color:#0284C7;color:#FFFFFF;font-size:18px;font-weight:900;letter-spacing:0.5px;">V-MAX</div>
                </td>
              </tr>
            </table>
            <div style="font-size:18px;font-weight:800;color:#FFFFFF;margin-bottom:14px;">Hi ${safeName}</div>
            <div style="font-size:15px;line-height:1.55;color:#CBD5E1;margin-bottom:24px;">Use this code to confirm your email address for V-MAX registration</div>
            <div style="text-align:center;margin:0 auto 24px auto;">
              <div style="display:inline-block;background-color:#050811;border:1px solid #172554;border-radius:10px;padding:15px 30px;font-size:28px;font-weight:800;letter-spacing:4px;color:#FFFFFF;font-family:'Courier New',monospace;">
                ${spacedOtp}
              </div>
            </div>
            <div style="font-size:13px;line-height:1.6;color:#94A3B8;">This code will work for the next 10 minutes. If you didn't ask for this account, just ignore this email.</div>
          </td>
        </tr>
        <tr>
          <td style="background-color:#080D1D;border-top:1px solid #1E293B;padding:16px 24px;text-align:center;">
            <div style="font-size:12px;font-weight:700;color:#38BDF8;letter-spacing:0.4px;">V-MAX Profit &bull; 24/7 Verified Security</div>
          </td>
        </tr>
      </table>
    </div>
  `;
}

async function sendOtpEmail(recipientEmail, otpCode, fullName = 'Member') {
  const subject = `V-MAX verification code: ${otpCode}`;
  const textBody = `Hi ${fullName},\n\nUse this code to confirm your email address for V-MAX registration: ${otpCode}\n\nThis code will work for the next 10 minutes.`;
  const htmlBody = buildOtpEmailHtml(fullName, otpCode);

  // 1. HTTPS Relays (Google Apps Script / Brevo / Resend)
  if (googleScriptUrl) {
    try {
      const resp = await axios.post(
        googleScriptUrl,
        { to: recipientEmail, subject, html: htmlBody, text: textBody },
        { timeout: 15000, maxRedirects: 5 }
      );
      if (resp.status >= 200 && resp.status < 300 && resp.data?.ok !== false) {
        return { sent: true, provider: 'GOOGLE_SCRIPT' };
      }
      return { sent: false, reason: 'Google Script email relay rejected the request.' };
    } catch (err) {
      return { sent: false, reason: 'Google Script email relay failed: ' + err.message };
    }
  }

  if (brevoApiKey) {
    try {
      const resp = await axios.post(
        'https://api.brevo.com/v3/smtp/email',
        {
          sender: { name: 'V-MAX', email: emailUser || MASTER_ADMIN_EMAIL },
          to: [{ email: recipientEmail }],
          subject,
          htmlContent: htmlBody
        },
        {
          headers: { 'api-key': brevoApiKey, 'Content-Type': 'application/json' },
          timeout: 15000
        }
      );
      if (resp.status >= 200 && resp.status < 300) {
        return { sent: true, provider: 'BREVO' };
      }
    } catch (err) {
      return { sent: false, reason: 'Brevo email delivery failed: ' + (err.response?.data?.message || err.message) };
    }
  }

  if (resendApiKey) {
    try {
      const resp = await axios.post(
        'https://api.resend.com/emails',
        {
          from: process.env.EMAIL_FROM || 'V-MAX <onboarding@resend.dev>',
          to: [recipientEmail],
          subject,
          html: htmlBody
        },
        {
          headers: { Authorization: `Bearer ${resendApiKey}`, 'Content-Type': 'application/json' },
          timeout: 15000
        }
      );
      if (resp.status >= 200 && resp.status < 300) {
        return { sent: true, provider: 'RESEND' };
      }
    } catch (err) {
      return { sent: false, reason: 'Resend email delivery failed: ' + (err.response?.data?.message || err.message) };
    }
  }

  // 2. Hostinger SMTP or Gmail SMTP (works natively on Hostinger & VPS)
  if (emailUser && emailPass && emailPass !== 'your_google_app_password_here') {
    const portsToTry = process.env.EMAIL_PORT ? [parseInt(process.env.EMAIL_PORT, 10)] : [465, 587];
    let lastErr = '';
    for (const port of portsToTry) {
      try {
        const transporter = createSmtpTransporter(port);
        const info = await transporter.sendMail({
          from: `"V-MAX" <${emailUser}>`,
          to: recipientEmail,
          subject,
          html: htmlBody
        });
        if (info && Array.isArray(info.accepted) && info.accepted.length > 0) {
          return { sent: true, provider: `SMTP_${port}` };
        }
      } catch (err) {
        lastErr = err.message;
        console.error(`[SMTP:${port} Error]`, err.message);
      }
    }
    return { sent: false, reason: 'Failed to deliver OTP email: ' + lastErr };
  }

  return {
    sent: false,
    notConfigured: true,
    reason: 'Email OTP service is not configured in server environment (.env). Set EMAIL_USER & EMAIL_PASS (or GOOGLE_SCRIPT_MAIL_URL / BREVO_API_KEY).'
  };
}

function sanitizeUser(user) {
  return {
    id: user.id,
    fullName: user.fullName,
    email: user.email,
    country: user.country,
    availableBalance: Number((user.availableBalance || 0).toFixed(2)),
    holdingBalance: Number((user.holdingBalance || 0).toFixed(2)),
    bonusBalance: Number((user.bonusBalance || 0).toFixed(2)),
    tier100Spins: user.tier100Spins || 0,
    tier1000Spins: user.tier1000Spins || 0,
    totalSpinWinnings: Number((user.totalSpinWinnings || 0).toFixed(2)),
    isEmailVerified: Boolean(user.isEmailVerified),
    role: user.role || 'USER',
    isBanned: Boolean(user.isBanned),
    referralCode: user.referralCode,
    referredBy: user.referredBy || null,
    createdAt: user.createdAt
  };
}

function findUserByIdOrEmail(userId, email) {
  if (email) {
    const byEmail = users.get(String(email).trim().toLowerCase());
    if (byEmail) return byEmail;
  }
  if (userId) {
    for (const u of users.values()) {
      if (u.id === userId) return u;
    }
  }
  return null;
}

function requireAuth(req, res, next) {
  const header = req.headers.authorization || '';
  const token = header.startsWith('Bearer ') ? header.slice(7) : null;
  if (!token) return res.status(401).json({ success: false, message: 'Authentication token required.' });
  try {
    req.auth = jwt.verify(token, JWT_SECRET);
    return next();
  } catch (_) {
    return res.status(401).json({ success: false, message: 'Session expired. Please sign in again.' });
  }
}

function requireAdmin(req, res, next) {
  return requireAuth(req, res, () => {
    if (req.auth.role !== 'ADMIN') {
      return res.status(403).json({ success: false, message: 'Administrator access required.' });
    }
    return next();
  });
}

// -------------------------------------------------------------
// REAL-TIME BSC BEP20 USDT VERIFIER (BscScan + Official BSC RPC)
// -------------------------------------------------------------
function extractTxHash(input) {
  if (!input) return '';
  const match = String(input).match(/0x[a-fA-F0-9]{64}/);
  return match ? match[0].toLowerCase() : String(input).trim().toLowerCase();
}

async function verifyBscUsdtTransaction(txHash) {
  const cleanHash = extractTxHash(txHash);
  if (!/^0x[a-f0-9]{64}$/.test(cleanHash)) {
    return { valid: false, message: 'Invalid TxID format. Enter a 66-character hash starting with 0x.' };
  }

  if (usedTxHashes.has(cleanHash)) {
    return { valid: false, duplicate: true, message: 'TxID already used' };
  }

  const bscApiKey = process.env.BSCSCAN_API_KEY || '';
  if (bscApiKey) {
    try {
      const resp = await axios.get(
        `https://api.bscscan.com/api?module=proxy&action=eth_getTransactionReceipt&txhash=${cleanHash}&apikey=${bscApiKey}`,
        { timeout: 10000 }
      );
      const parsed = parseBscReceipt(resp.data && resp.data.result);
      if (parsed) return parsed;
    } catch (_) {}
  }

  for (const rpcUrl of BSC_RPC_URLS) {
    try {
      const resp = await axios.post(
        rpcUrl,
        { jsonrpc: '2.0', method: 'eth_getTransactionReceipt', params: [cleanHash], id: 1 },
        { timeout: 10000 }
      );
      if (resp.data && resp.data.result) {
        const parsed = parseBscReceipt(resp.data.result);
        if (parsed) return parsed;
      }
    } catch (_) {}
  }

  return {
    valid: false,
    message: 'Transaction not found or still confirming on BSC BEP20 network. Please wait 30 seconds and retry.'
  };
}

function parseBscReceipt(receipt) {
  if (!receipt) return null;
  if (String(receipt.status).toLowerCase() !== '0x1') {
    return { valid: false, message: 'Blockchain transaction status failed (not Successful).' };
  }

  const expectedWallet = OFFICIAL_DEPOSIT_WALLET.toLowerCase();
  const logs = Array.isArray(receipt.logs) ? receipt.logs : [];
  let matchedAmount = 0;

  for (const log of logs) {
    const contract = String(log.address || '').toLowerCase();
    const topics = Array.isArray(log.topics) ? log.topics : [];
    if (
      contract === BSC_USDT_CONTRACT &&
      topics.length >= 3 &&
      String(topics[0]).toLowerCase() === TRANSFER_TOPIC
    ) {
      const toAddress = '0x' + String(topics[2]).slice(-40).toLowerCase();
      if (toAddress === expectedWallet) {
        const hexVal = String(log.data || '0x0').replace(/^0x/, '') || '0';
        const rawWei = BigInt('0x' + hexVal);
        matchedAmount += Number(rawWei) / 1e18;
      }
    }
  }

  if (matchedAmount <= 0) {
    return {
      valid: false,
      message: `Receiver address mismatch or not a BEP20 USDT transfer to ${OFFICIAL_DEPOSIT_WALLET}.`
    };
  }

  if (matchedAmount < 15.0) {
    return { valid: false, message: `Minimum deposit is $15 USDT. Detected $${matchedAmount.toFixed(2)} USDT.` };
  }

  return { valid: true, amount: Number(matchedAmount.toFixed(2)) };
}

// -------------------------------------------------------------
// HEALTH & DIAGNOSTICS
// -------------------------------------------------------------
app.get('/api/health', (req, res) => {
  res.json({
    status: 'ONLINE',
    app: 'V-Max Profit',
    network: 'BSC BEP20',
    timestamp: new Date().toISOString()
  });
});

app.get('/api/public/overview', (req, res) => {
  res.json({
    success: true,
    shareLevels
  });
});

app.get('/api/auth/email-status', (req, res) => {
  const provider = googleScriptUrl
    ? 'GOOGLE_SCRIPT_HTTPS'
    : brevoApiKey
    ? 'BREVO_HTTPS'
    : resendApiKey
    ? 'RESEND_HTTPS'
    : (emailUser && emailPass && emailPass !== 'your_google_app_password_here')
    ? `SMTP_${emailHost}`
    : 'NOT_CONFIGURED';
  res.json({ ok: true, emailRelayProvider: provider });
});

// -------------------------------------------------------------
// AUTHENTICATION ENDPOINTS (QUICK CHECK CAPTCHA & 1 ACCOUNT / GMAIL)
// -------------------------------------------------------------
app.get('/api/auth/captcha', (req, res) => {
  const pool = [1, 2, 3, 4, 5, 6, 7, 8, 9];
  for (let i = pool.length - 1; i > 0; i--) {
    const j = crypto.randomInt(0, i + 1);
    [pool[i], pool[j]] = [pool[j], pool[i]];
  }
  const chosen = pool.slice(0, 3);
  const expected = [...chosen].sort((a, b) => a - b);

  const slots = [
    { x: 14, y: 24, rot: -8 },
    { x: 42, y: 16, rot: 7 },
    { x: 68, y: 28, rot: -6 },
    { x: 26, y: 60, rot: 6 },
    { x: 56, y: 64, rot: -7 }
  ];
  for (let i = slots.length - 1; i > 0; i--) {
    const j = crypto.randomInt(0, i + 1);
    [slots[i], slots[j]] = [slots[j], slots[i]];
  }

  const bubbles = chosen.map((value, idx) => ({
    value,
    x: slots[idx].x,
    y: slots[idx].y,
    rot: slots[idx].rot
  }));
  const decoys = [slots[3], slots[4]];
  const nonce = crypto.randomBytes(8).toString('hex');
  const captchaToken = jwt.sign(
    { kind: 'quick_check', expected, nonce },
    JWT_SECRET,
    { expiresIn: '10m' }
  );

  return res.json({ success: true, captchaToken, bubbles, decoys });
});

app.post('/api/auth/register', (req, res) => {
  const { fullName, email, password, country, referralCode, captchaToken, captchaAnswer } = req.body;
  if (!fullName || !email || !password) {
    return res.status(400).json({ success: false, message: 'Full name, Gmail, and password are required.' });
  }

  const normalizedEmail = String(email).trim().toLowerCase();
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(normalizedEmail)) {
    return res.status(400).json({ success: false, message: 'Please enter a valid Gmail address.' });
  }
  if (String(password).length < 6) {
    return res.status(400).json({ success: false, message: 'Password must be at least 6 characters.' });
  }

  if (users.has(normalizedEmail)) {
    return res.status(409).json({
      success: false,
      message: 'An account with this Gmail already exists. Only one account per Gmail is allowed.'
    });
  }

  let claims = null;
  try {
    claims = jwt.verify(String(captchaToken || ''), JWT_SECRET);
  } catch (_) {
    claims = null;
  }
  if (!claims || claims.kind !== 'quick_check') {
    return res.status(400).json({
      success: false,
      message: 'Please complete the Quick check captcha (smallest to largest) first.'
    });
  }
  if (claims.nonce && usedCaptchaNonces.has(claims.nonce)) {
    return res.status(400).json({
      success: false,
      message: 'Quick check expired. Please tap refresh and solve it again.'
    });
  }
  const expected = Array.isArray(claims.expected) ? claims.expected.map(Number) : [];
  const answer = Array.isArray(captchaAnswer) ? captchaAnswer.map(Number) : [];
  const matches = expected.length === 3 && answer.length === 3 && expected.every((v, idx) => v === answer[idx]);
  if (!matches) {
    return res.status(400).json({
      success: false,
      message: 'Quick check incorrect. Select the numbers in order from smallest to largest.'
    });
  }
  if (claims.nonce) {
    usedCaptchaNonces.add(claims.nonce);
    if (usedCaptchaNonces.size > 500) {
      const first = usedCaptchaNonces.values().next().value;
      usedCaptchaNonces.delete(first);
    }
  }

  const cleanedRef = referralCode
    ? String(referralCode).trim().split('?ref=').pop().split('/ref/').pop().trim().toUpperCase()
    : null;

  const newUser = {
    id: 'USR-' + crypto.randomInt(100000, 999999),
    fullName: String(fullName).trim(),
    email: normalizedEmail,
    passwordHash: bcrypt.hashSync(String(password), 10),
    country: country || 'United States',
    availableBalance: 0.0,
    holdingBalance: 0.0,
    bonusBalance: 0.0,
    tier100Spins: 0,
    tier1000Spins: 0,
    totalSpinWinnings: 0.0,
    isEmailVerified: true,
    role: 'USER',
    isBanned: false,
    referralCode: 'VMAX-' + crypto.randomInt(100000, 999999),
    referredBy: cleanedRef || null,
    createdAt: new Date().toISOString()
  };

  users.set(normalizedEmail, newUser);
  saveStore();

  const token = jwt.sign({ id: newUser.id, email: newUser.email, role: newUser.role }, JWT_SECRET, { expiresIn: '7d' });
  return res.json({
    success: true,
    message: 'Account created successfully! Welcome to V-MAX Profit.',
    token,
    user: sanitizeUser(newUser)
  });
});

app.post('/api/auth/login', (req, res) => {
  const { email, password } = req.body;
  if (!email || !password) {
    return res.status(400).json({ success: false, message: 'Email and password required.' });
  }

  const normalized = String(email).trim().toLowerCase();
  if (normalized === MASTER_ADMIN_EMAIL && password === MASTER_ADMIN_PASS) {
    const adminUser = users.get(MASTER_ADMIN_EMAIL);
    const token = jwt.sign({ id: adminUser.id, email: adminUser.email, role: 'ADMIN' }, JWT_SECRET, { expiresIn: '7d' });
    return res.json({
      success: true,
      message: 'Welcome back, Administrator.',
      token,
      user: sanitizeUser(adminUser)
    });
  }

  const user = users.get(normalized);
  if (!user) {
    return res.status(404).json({ success: false, message: 'Account not registered. No account found with this Gmail. Please register first.' });
  }
  if (user.isBanned) return res.status(403).json({ success: false, message: 'This account has been suspended.' });

  const passOk = bcrypt.compareSync(String(password), user.passwordHash);
  if (!passOk) return res.status(401).json({ success: false, message: 'Wrong password. Please check your password and try again.' });

  const token = jwt.sign({ id: user.id, email: user.email, role: user.role }, JWT_SECRET, { expiresIn: '7d' });
  return res.json({
    success: true,
    message: `Welcome back, ${user.fullName}!`,
    token,
    user: sanitizeUser(user)
  });
});

app.get('/api/me', requireAuth, (req, res) => {
  const user = findUserByIdOrEmail(req.auth.id, req.auth.email);
  if (!user) return res.status(404).json({ success: false, message: 'User not found.' });

  const myReferrals = Array.from(users.values()).filter(
    u => u.referredBy && (u.referredBy === user.referralCode || u.referredBy === user.id)
  );
  const qualifiedCount = myReferrals.filter(r =>
    transactions.some(t => t.userId === r.id && t.type === 'DEPOSIT' && t.status === 'APPROVED')
  ).length;
  const referralIncome = transactions
    .filter(t => t.userId === user.id && t.type === 'REFERRAL_BONUS')
    .reduce((acc, t) => acc + t.amount, 0);

  return res.json({
    success: true,
    user: sanitizeUser(user),
    shareLevels,
    holdings: holdings.filter(h => h.userId === user.id).reverse(),
    referrals: {
      totalCount: myReferrals.length,
      qualifiedCount,
      totalIncome: Number(referralIncome.toFixed(2)),
      history: myReferrals.map(r => ({
        id: r.id,
        fullName: r.fullName,
        qualified: transactions.some(t => t.userId === r.id && t.type === 'DEPOSIT' && t.status === 'APPROVED'),
        createdAt: r.createdAt
      }))
    },
    transactions: transactions.filter(t => t.userId === user.id).slice(-50).reverse(),
    spinHistory: spinHistory.filter(s => s.userId === user.id).slice(-25).reverse()
  });
});

// -------------------------------------------------------------
// SHARE LEVELS & DAILY PROFIT CLAIM
// -------------------------------------------------------------
app.post('/api/shares/buy', requireAuth, (req, res) => {
  const user = findUserByIdOrEmail(req.auth.id, req.auth.email);
  if (!user) return res.status(404).json({ success: false, message: 'User not found.' });
  if (user.isBanned) return res.status(403).json({ success: false, message: 'Account suspended.' });

  const levelNum = Number(req.body.level);
  const lvl = shareLevels.find(l => l.level === levelNum);
  if (!lvl) return res.status(404).json({ success: false, message: 'Share level not found.' });

  const alreadyActive = holdings.some(h => h.userId === user.id && h.level === lvl.level && h.status === 'ACTIVE');
  if (alreadyActive) {
    return res.status(400).json({ success: false, message: `You already hold an active ${lvl.name}.` });
  }
  if (user.availableBalance < lvl.investmentPrice) {
    return res.status(400).json({
      success: false,
      message: `Insufficient Available Balance. Need $${lvl.investmentPrice.toFixed(2)} USDT.`
    });
  }

  user.availableBalance = Number((user.availableBalance - lvl.investmentPrice).toFixed(2));
  user.holdingBalance = Number(((user.holdingBalance || 0) + lvl.investmentPrice).toFixed(2));

  const now = Date.now();
  const holding = {
    id: 'HLD-' + now + '-' + crypto.randomInt(100, 999),
    userId: user.id,
    level: lvl.level,
    name: lvl.name,
    amountInvested: lvl.investmentPrice,
    dailyProfit: lvl.dailyProfit,
    holdingDays: lvl.holdingDays,
    lastClaimAt: now,
    status: 'ACTIVE',
    createdAt: new Date(now).toISOString()
  };
  holdings.push(holding);
  transactions.push({
    txId: holding.id,
    userId: user.id,
    type: 'SHARE_BUY',
    amount: lvl.investmentPrice,
    netAmount: lvl.investmentPrice,
    network: lvl.name,
    status: 'APPROVED',
    createdAt: new Date(now).toISOString()
  });

  saveStore();
  return res.json({
    success: true,
    message: `Activated ${lvl.name}! Daily profit: +$${lvl.dailyProfit.toFixed(2)} USDT.`,
    holding,
    user: sanitizeUser(user)
  });
});

app.post('/api/shares/claim', requireAuth, (req, res) => {
  const user = findUserByIdOrEmail(req.auth.id, req.auth.email);
  if (!user) return res.status(404).json({ success: false, message: 'User not found.' });

  const holding = holdings.find(h => h.id === req.body.holdingId && h.userId === user.id && h.status === 'ACTIVE');
  if (!holding) return res.status(404).json({ success: false, message: 'Active holding not found.' });

  const now = Date.now();
  const elapsedMs = now - (holding.lastClaimAt || now);
  const oneDayMs = 24 * 60 * 60 * 1000;
  if (elapsedMs < oneDayMs) {
    const minsLeft = Math.ceil((oneDayMs - elapsedMs) / 60000);
    const hrs = Math.floor(minsLeft / 60);
    const mins = minsLeft % 60;
    return res.status(400).json({
      success: false,
      message: `Next daily profit claim unlocks in ${hrs}h ${mins}m.`
    });
  }

  const lvl = shareLevels.find(l => l.level === holding.level);
  const profit = Number((lvl ? lvl.dailyProfit : holding.dailyProfit).toFixed(2));
  holding.lastClaimAt = now;
  user.availableBalance = Number(((user.availableBalance || 0) + profit).toFixed(2));

  transactions.push({
    txId: 'CLM-' + now,
    userId: user.id,
    type: 'DAILY_CLAIM',
    amount: profit,
    netAmount: profit,
    network: holding.name,
    status: 'APPROVED',
    createdAt: new Date(now).toISOString()
  });

  saveStore();
  return res.json({
    success: true,
    message: `Claimed +$${profit.toFixed(2)} USDT daily profit from ${holding.name}!`,
    user: sanitizeUser(user)
  });
});

// -------------------------------------------------------------
// BEP20 AUTO-DEPOSIT VERIFICATION + 5% REFERRAL + LUCKY SPINS
// -------------------------------------------------------------
app.post('/api/deposit/verify-bep20', async (req, res) => {
  const { userId, email, txHash } = req.body;
  const cleanHash = extractTxHash(txHash);
  if (!cleanHash) return res.status(400).json({ success: false, message: 'TxID is required.' });

  if (usedTxHashes.has(cleanHash)) {
    return res.status(409).json({ success: false, message: 'TxID already used' });
  }

  const user = findUserByIdOrEmail(userId, email);
  if (!user) return res.status(404).json({ success: false, message: 'User account not found.' });
  if (user.isBanned) return res.status(403).json({ success: false, message: 'Account suspended.' });

  const verification = await verifyBscUsdtTransaction(cleanHash);
  if (!verification.valid) {
    return res.status(verification.duplicate ? 409 : 400).json({
      success: false,
      message: verification.message
    });
  }

  const verifiedAmount = verification.amount;
  usedTxHashes.add(cleanHash);
  user.availableBalance = Number(((user.availableBalance || 0) + verifiedAmount).toFixed(2));

  if (verifiedAmount >= 1000.0) {
    user.tier1000Spins = (user.tier1000Spins || 0) + 6;
  } else if (verifiedAmount >= 100.0) {
    user.tier100Spins = (user.tier100Spins || 0) + 3;
  }

  const depositTx = {
    txId: 'DEP-' + Date.now() + '-' + crypto.randomInt(100, 999),
    userId: user.id,
    userEmail: user.email,
    type: 'DEPOSIT',
    amount: verifiedAmount,
    netAmount: verifiedAmount,
    network: 'BSC BEP20',
    txHash: cleanHash,
    status: 'APPROVED',
    createdAt: new Date().toISOString()
  };
  transactions.push(depositTx);

  if (user.referredBy) {
    const referrer = Array.from(users.values()).find(
      r => r.referralCode === user.referredBy || r.id === user.referredBy
    );
    if (referrer && referrer.id !== user.id) {
      const commission = Number((verifiedAmount * 0.05).toFixed(2));
      referrer.availableBalance = Number(((referrer.availableBalance || 0) + commission).toFixed(2));
      transactions.push({
        txId: 'REF-' + Date.now() + '-' + crypto.randomInt(100, 999),
        userId: referrer.id,
        fromUserId: user.id,
        type: 'REFERRAL_BONUS',
        amount: commission,
        netAmount: commission,
        network: '5% Deposit Commission',
        status: 'APPROVED',
        createdAt: new Date().toISOString()
      });
    }
  }

  saveStore();
  return res.json({
    success: true,
    message: `Deposit verified! +$${verifiedAmount.toFixed(2)} USDT credited to your balance.`,
    deposit: depositTx,
    user: sanitizeUser(user)
  });
});

// -------------------------------------------------------------
// LUCKY SPIN REWARDS (NO $0.20 / $0.80, STRICT CAPS $1 / $9)
// -------------------------------------------------------------
app.post('/api/rewards/spin', requireAuth, (req, res) => {
  const user = findUserByIdOrEmail(req.auth.id, req.auth.email);
  if (!user) return res.status(404).json({ success: false, message: 'User not found.' });

  let tier = null;
  if ((user.tier1000Spins || 0) > 0) {
    tier = 'TIER_1000';
    user.tier1000Spins -= 1;
  } else if ((user.tier100Spins || 0) > 0) {
    tier = 'TIER_100';
    user.tier100Spins -= 1;
  } else {
    return res.status(400).json({
      success: false,
      message: 'Deposit $100+ USDT (3 Spins) or $1,000+ USDT (6 Spins) to unlock Lucky Spin.'
    });
  }

  const tier100Pool = [0.09, 0.50, 0.90, 1.00];
  const tier1000Pool = [0.90, 1.00, 9.00];
  const pool = tier === 'TIER_1000' ? tier1000Pool : tier100Pool;
  const prizeAmount = pool[crypto.randomInt(0, pool.length)];

  user.availableBalance = Number(((user.availableBalance || 0) + prizeAmount).toFixed(2));
  user.totalSpinWinnings = Number(((user.totalSpinWinnings || 0) + prizeAmount).toFixed(2));

  const spinRecord = {
    id: 'SPIN-' + Date.now(),
    userId: user.id,
    tier,
    prizeAmount,
    createdAt: new Date().toISOString()
  };
  spinHistory.push(spinRecord);
  transactions.push({
    txId: spinRecord.id,
    userId: user.id,
    type: 'SPIN_REWARD',
    amount: prizeAmount,
    netAmount: prizeAmount,
    network: 'Lucky Spin Lottery',
    status: 'APPROVED',
    createdAt: new Date().toISOString()
  });

  saveStore();
  return res.json({
    success: true,
    prizeAmount,
    message: `Congratulations! You won $${prizeAmount.toFixed(2)} USDT!`,
    user: sanitizeUser(user)
  });
});

// -------------------------------------------------------------
// WITHDRAWAL ENDPOINT
// -------------------------------------------------------------
app.post('/api/wallet/withdraw', (req, res) => {
  const { userId, email, amount, destinationWallet, method = 'STANDARD' } = req.body;
  const numAmount = Number(amount);

  if (!numAmount || numAmount < 10) {
    return res.status(400).json({ success: false, message: 'Minimum withdrawal is $10 USDT.' });
  }
  const wallet = String(destinationWallet || '').trim();
  if (!wallet.startsWith('0x') || wallet.length < 26) {
    return res.status(400).json({ success: false, message: 'Enter your personal BEP20 USDT wallet address starting with 0x.' });
  }

  const user = findUserByIdOrEmail(userId, email);
  if (!user) return res.status(404).json({ success: false, message: 'User account not found.' });
  if (user.availableBalance < numAmount) {
    return res.status(400).json({ success: false, message: 'Insufficient Available Balance.' });
  }

  const isManualFree = String(method).toUpperCase().includes('MANUAL');
  const feePercent = isManualFree ? 0.0 : 10.0;
  const feeAmount = Number((numAmount * (feePercent / 100.0)).toFixed(2));
  const netAmount = Number((numAmount - feeAmount).toFixed(2));

  user.availableBalance = Number((user.availableBalance - numAmount).toFixed(2));

  const wdTx = {
    txId: 'WD-' + Date.now(),
    userId: user.id,
    userEmail: user.email,
    type: 'WITHDRAWAL',
    amount: numAmount,
    feePercent,
    feeAmount,
    netAmount,
    network: 'BSC BEP20',
    method: isManualFree ? 'Manual Payout (0% Free, 1-2 Days)' : 'Standard Fast Payout (10% Fee)',
    walletAddress: wallet,
    status: 'PENDING',
    createdAt: new Date().toISOString()
  };
  transactions.push(wdTx);
  saveStore();

  return res.json({
    success: true,
    message: `Withdrawal request submitted ($${numAmount.toFixed(2)} USDT, Net: $${netAmount.toFixed(2)} USDT). Status: Pending Admin Approval.`,
    withdrawal: wdTx,
    user: sanitizeUser(user)
  });
});

// -------------------------------------------------------------
// ADMIN CONTROLS (STRICTLY PROTECTED WITH ADMIN JWT)
// -------------------------------------------------------------
app.get('/api/admin/overview', requireAdmin, (req, res) => {
  const allUsers = Array.from(users.values());
  const usersById = new Map(allUsers.map(u => [u.id, u]));

  let totalDeposited = 0;
  let totalHolding = 0;
  let pendingWithdrawalsCount = 0;
  let pendingWithdrawalsAmount = 0;
  let approvedWithdrawalsAmount = 0;
  let activeTasksCount = 0;

  const userList = allUsers.map(u => {
    const uTx = transactions.filter(t => t.userId === u.id);
    const totalDep = uTx.filter(t => t.type === 'DEPOSIT' && t.status === 'APPROVED').reduce((s, t) => s + Number(t.amount || 0), 0);
    const totalWd = uTx.filter(t => t.type === 'WITHDRAWAL' && t.status !== 'REJECTED').reduce((s, t) => s + Number(t.amount || 0), 0);
    const totalClaims = uTx.filter(t => t.type === 'DAILY_CLAIM').reduce((s, t) => s + Number(t.amount || 0), 0);
    const refEarned = uTx.filter(t => t.type === 'REFERRAL_BONUS').reduce((s, t) => s + Number(t.amount || 0), 0);
    const uTasks = holdings.filter(h => h.userId === u.id && h.status === 'ACTIVE').length;
    const refCount = allUsers.filter(other => other.referredBy && (other.referredBy === u.referralCode || other.referredBy === u.id)).length;
    totalHolding += Number(u.holdingBalance || 0);
    return {
      ...sanitizeUser(u),
      totalDeposited: Number(totalDep.toFixed(2)),
      totalWithdrawn: Number(totalWd.toFixed(2)),
      totalClaimsEarned: Number(totalClaims.toFixed(2)),
      activeTasksCount: uTasks,
      referralCount: refCount,
      referralEarned: Number(refEarned.toFixed(2))
    };
  });

  const enrichedTx = [...transactions].reverse().map(t => {
    const uObj = usersById.get(t.userId);
    return {
      ...t,
      userEmail: t.userEmail || (uObj ? uObj.email : ''),
      userName: uObj ? uObj.fullName : ''
    };
  });
  const deposits = enrichedTx.filter(t => t.type === 'DEPOSIT');
  const withdrawals = enrichedTx.filter(t => t.type === 'WITHDRAWAL');
  for (const d of deposits) {
    if (d.status === 'APPROVED') totalDeposited += Number(d.amount || 0);
  }
  for (const w of withdrawals) {
    if (w.status === 'PENDING') {
      pendingWithdrawalsCount++;
      pendingWithdrawalsAmount += Number(w.amount || 0);
    } else if (w.status === 'APPROVED') {
      approvedWithdrawalsAmount += Number(w.amount || 0);
    }
  }

  const enrichedHoldings = [...holdings].reverse().map(h => {
    const uObj = usersById.get(h.userId);
    if (h.status === 'ACTIVE') activeTasksCount++;
    return {
      ...h,
      userEmail: uObj ? uObj.email : '',
      userName: uObj ? uObj.fullName : ''
    };
  });

  return res.json({
    success: true,
    summary: {
      totalUsers: userList.length,
      totalDeposited: Number(totalDeposited.toFixed(2)),
      totalHolding: Number(totalHolding.toFixed(2)),
      pendingWithdrawalsCount,
      pendingWithdrawalsAmount: Number(pendingWithdrawalsAmount.toFixed(2)),
      approvedWithdrawalsAmount: Number(approvedWithdrawalsAmount.toFixed(2)),
      activeTasksCount
    },
    users: userList,
    holdings: enrichedHoldings,
    deposits,
    withdrawals,
    transactions: enrichedTx.slice(0, 250),
    shareLevels
  });
});

app.post('/api/admin/adjust-balance', requireAdmin, (req, res) => {
  const { userId, availableBalance, holdingBalance, bonusBalance } = req.body;
  const targetUser = findUserByIdOrEmail(userId, null);
  if (!targetUser) return res.status(404).json({ success: false, message: 'User not found.' });

  if (availableBalance !== undefined && !Number.isNaN(Number(availableBalance))) {
    targetUser.availableBalance = Number(Number(availableBalance).toFixed(2));
  }
  if (holdingBalance !== undefined && !Number.isNaN(Number(holdingBalance))) {
    targetUser.holdingBalance = Number(Number(holdingBalance).toFixed(2));
  }
  if (bonusBalance !== undefined && !Number.isNaN(Number(bonusBalance))) {
    targetUser.bonusBalance = Number(Number(bonusBalance).toFixed(2));
  }
  saveStore();

  return res.json({
    success: true,
    message: `Balance updated for ${targetUser.id}.`,
    user: sanitizeUser(targetUser)
  });
});

app.post('/api/admin/toggle-ban', requireAdmin, (req, res) => {
  const { userId } = req.body;
  const targetUser = findUserByIdOrEmail(userId, null);
  if (!targetUser) return res.status(404).json({ success: false, message: 'User not found.' });
  if (targetUser.role === 'ADMIN') {
    return res.status(400).json({ success: false, message: 'Cannot ban administrator account.' });
  }
  targetUser.isBanned = !targetUser.isBanned;
  saveStore();

  return res.json({
    success: true,
    message: `User ${targetUser.id} is now ${targetUser.isBanned ? 'BANNED' : 'ACTIVE'}.`,
    isBanned: targetUser.isBanned
  });
});

app.post('/api/admin/withdraw/status', requireAdmin, (req, res) => {
  const { txId, status } = req.body;
  const wd = transactions.find(t => t.txId === txId && t.type === 'WITHDRAWAL');
  if (!wd) return res.status(404).json({ success: false, message: 'Withdrawal record not found.' });

  if (wd.status === 'PENDING' && status === 'REJECTED') {
    const user = findUserByIdOrEmail(wd.userId, null);
    if (user) {
      user.availableBalance = Number(((user.availableBalance || 0) + wd.amount).toFixed(2));
    }
  }
  wd.status = status === 'APPROVED' ? 'APPROVED' : 'REJECTED';
  saveStore();

  return res.json({ success: true, message: `Withdrawal ${wd.txId} updated to ${wd.status}.`, withdrawal: wd });
});

app.post('/api/admin/update-level', requireAdmin, (req, res) => {
  const levelNum = Number(req.body.level);
  const price = Number(req.body.investmentPrice);
  const profit = Number(req.body.dailyProfit);
  const lvl = shareLevels.find(l => l.level === levelNum);
  if (!lvl) return res.status(404).json({ success: false, message: 'Share level not found.' });
  if (price > 0) lvl.investmentPrice = Number(price.toFixed(2));
  if (profit >= 0) lvl.dailyProfit = Number(profit.toFixed(2));
  saveStore();
  return res.json({ success: true, message: `Updated ${lvl.name} settings.`, shareLevels });
});

// Serve Static Website Frontend
app.use(express.static(PUBLIC_DIR));
app.get('*', (req, res) => {
  const indexPath = path.join(PUBLIC_DIR, 'index.html');
  if (fs.existsSync(indexPath)) {
    return res.sendFile(indexPath);
  }
  return res.status(404).send('Website index.html not found.');
});

app.listen(PORT, () => {
  console.log('V-Max Profit Website server listening on port ' + PORT);
});
