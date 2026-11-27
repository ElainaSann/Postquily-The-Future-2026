'use strict';

if (!global.crypto) {
  try {
    global.crypto = require('crypto').webcrypto || require('crypto');
  } catch (e) {
    global.crypto = require('crypto');
  }
}

const http = require('http');
const path = require('path');
const fs = require('fs');
const {
  default: makeWASocket,
  useMultiFileAuthState,
  DisconnectReason,
  fetchLatestBaileysVersion,
  Browsers,
  delay
} = require('@whiskeysockets/baileys');
const pino = require('pino');

const PORT = parseInt(process.env.WA_BOT_PORT || '3001', 10);
const AUTH_DIR = path.join(__dirname, 'auth_info');
const PHONE_CACHE_FILE = path.join(__dirname, 'bot_phone.json');

if (!fs.existsSync(AUTH_DIR)) {
  fs.mkdirSync(AUTH_DIR, { recursive: true });
}

let sock = null;
let isReady = false;
let isConnecting = false;
let pairingCodeRequested = false;

function normalizePhone(phone) {
  let cleaned = String(phone || '').replace(/[^0-9]/g, '');
  if (cleaned.startsWith('0')) {
    cleaned = '62' + cleaned.slice(1);
  } else if (cleaned.startsWith('8')) {
    cleaned = '62' + cleaned;
  }
  return cleaned;
}

function savePhoneCache(data) {
  try {
    const payload = JSON.stringify(data, null, 2);
    fs.writeFileSync(PHONE_CACHE_FILE, payload);
    fs.writeFileSync(path.join(AUTH_DIR, 'bot_phone.json'), payload);
  } catch (err) {
    console.error('[WA] Gagal menyimpan cache nomor:', err.message);
  }
}

function getPhoneCache() {
  try {
    if (fs.existsSync(PHONE_CACHE_FILE)) {
      return JSON.parse(fs.readFileSync(PHONE_CACHE_FILE, 'utf8'));
    }
    const authCache = path.join(AUTH_DIR, 'bot_phone.json');
    if (fs.existsSync(authCache)) {
      return JSON.parse(fs.readFileSync(authCache, 'utf8'));
    }
  } catch (err) {}
  return null;
}

async function resetAuthAndRestart() {
  console.log('[WA] Resetting bot authentication and restarting...');
  isReady = false;
  pairingCodeRequested = false;

  if (sock) {
    try {
      await sock.logout();
    } catch (e) {}
    try {
      sock.ev?.removeAllListeners();
      sock.ws?.removeAllListeners();
      sock.ws?.close();
    } catch (e) {}
    sock = null;
  }

  try {
    if (fs.existsSync(AUTH_DIR)) {
      fs.rmSync(AUTH_DIR, { recursive: true, force: true });
    }
    fs.mkdirSync(AUTH_DIR, { recursive: true });
  } catch (err) {
    console.error('[WA] Error clearing AUTH_DIR:', err.message);
  }

  savePhoneCache({
    phone: '',
    rawInput: '',
    lastPairingCode: '',
    registered: false,
    updatedAt: new Date().toISOString()
  });

  isConnecting = false;
  await startBot();
}

async function requestPairing(phoneNumber, force = false) {
  const cleanPhone = normalizePhone(phoneNumber);
  if (!cleanPhone || cleanPhone.length < 9) {
    throw new Error('Nomor telepon tidak valid. Gunakan format contoh: 08123456789 atau 628123456789');
  }

  const isAlreadyRegistered = Boolean(sock?.authState?.creds?.registered);
  const cache = getPhoneCache();

  // If force requested, or if already registered, or if phone changed from previous registered number:
  if (force || isAlreadyRegistered || (cache?.phone && cache.phone !== cleanPhone && cache.registered)) {
    console.log(`[WA] Re-pairing requested for ${cleanPhone}. Resetting previous auth state...`);
    await resetAuthAndRestart();
  } else if (!sock && !isConnecting) {
    await startBot();
  }

  // Wait for websocket connection to be ready
  let ready = false;
  for (let i = 0; i < 40; i++) {
    if (sock?.ws?.isOpen) {
      ready = true;
      break;
    }
    await delay(500);
  }

  if (!ready || !sock?.ws?.isOpen) {
    throw new Error('Koneksi ke server WhatsApp belum siap. Silakan tunggu beberapa detik dan coba lagi.');
  }

  const rawCode = await sock.requestPairingCode(cleanPhone);
  const code = rawCode?.match(/.{1,4}/g)?.join('-') || rawCode;
  pairingCodeRequested = true;

  savePhoneCache({
    phone: cleanPhone,
    rawInput: phoneNumber,
    lastPairingCode: code,
    registered: false,
    updatedAt: new Date().toISOString()
  });

  console.log('\n======================================================');
  console.log(' [POSTQUILY WA BOT] Kode Pairing Whatsapp bot:');
  console.log(' >>> ' + code + ' <<< (Raw: ' + rawCode + ')');
  console.log(' Phone: +' + cleanPhone);
  console.log(' Buka WhatsApp di HP > Perangkat Tertaut > Tautkan Perangkat > Tautkan dengan nomor telepon');
  console.log('======================================================\n');

  return { registered: false, code, rawCode, phone: cleanPhone };
}

async function startBot() {
  if (isConnecting) return;
  isConnecting = true;

  try {
    if (sock) {
      try {
        sock.ev?.removeAllListeners();
        sock.ws?.removeAllListeners();
        sock.ws?.close();
      } catch (e) {}
      sock = null;
    }

    const { state, saveCreds } = await useMultiFileAuthState(AUTH_DIR);
    const { version, isLatest } = await fetchLatestBaileysVersion();
    console.log(`Using Baileys v${version.join('.')}, isLatest: ${isLatest}`);

    sock = makeWASocket({
      version,
      logger: pino({ level: 'silent' }),
      auth: state,
      printQRInTerminal: false,
      browser: Browsers.ubuntu('Chrome'),
      syncFullHistory: false,
      markOnlineOnConnect: true,
      connectTimeoutMs: 60000,
      defaultQueryTimeoutMs: 60000,
      keepAliveIntervalMs: 25000,
    });

    sock.ev.on('creds.update', async () => {
      await saveCreds();
      if (sock?.authState?.creds?.registered && sock?.user?.id) {
        const userPhone = sock.user.id.split(':')[0].split('@')[0];
        savePhoneCache({
          phone: userPhone,
          jid: sock.user.id,
          name: sock.user.name || '',
          registered: true,
          updatedAt: new Date().toISOString()
        });
      }
    });

    sock.ev.on('connection.update', async (update) => {
      const { connection, lastDisconnect, qr } = update;

      if (connection === 'close') {
        isReady = false;
        isConnecting = false;
        const statusCode = lastDisconnect?.error?.output?.statusCode;
        const isLoggedOut = statusCode === DisconnectReason.loggedOut;
        console.log(`[WA] Connection closed due to:`, lastDisconnect?.error?.message || statusCode, `, isLoggedOut: ${isLoggedOut}`);

        if (!isLoggedOut) {
          console.log('[WA] Reconnecting in 3s...');
          setTimeout(() => startBot(), 3000);
        } else {
          console.log('[WA] Device logged out. Clearing auth_info and re-initializing...');
          try {
            fs.rmSync(AUTH_DIR, { recursive: true, force: true });
            fs.mkdirSync(AUTH_DIR, { recursive: true });
          } catch(e) {}
          setTimeout(() => startBot(), 3000);
        }
      } else if (connection === 'open') {
        isReady = true;
        isConnecting = false;
        console.log('\n======================================================');
        console.log(' [POSTQUILY WA BOT] Berhasil terhubung ke Whatsapp');
        console.log(' User ID:', sock.user?.id);
        console.log('======================================================\n');

        const userPhone = (sock.user?.id || '').split(':')[0].split('@')[0];
        savePhoneCache({
          phone: userPhone,
          jid: sock.user?.id,
          name: sock.user?.name || '',
          registered: true,
          updatedAt: new Date().toISOString()
        });
      }
    });

    isConnecting = false;
  } catch (err) {
    isConnecting = false;
    console.error('[WA] Failed to start bot:', err);
    setTimeout(() => startBot(), 5000);
  }
}

// HTTP API Server
const server = http.createServer(async (req, res) => {
  const url = new URL(req.url, `http://${req.headers.host || 'localhost'}`);
  const method = req.method.toUpperCase();

  const sendJson = (status, payload) => {
    res.writeHead(status, {
      'Content-Type': 'application/json; charset=utf-8',
      'Access-Control-Allow-Origin': '*'
    });
    res.end(JSON.stringify(payload));
  };

  // CORS preflight
  if (method === 'OPTIONS') {
    res.writeHead(204, {
      'Access-Control-Allow-Origin': '*',
      'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
      'Access-Control-Allow-Headers': 'Content-Type'
    });
    return res.end();
  }

  // Health / Status endpoint
  if (method === 'GET' && (url.pathname === '/health' || url.pathname === '/status')) {
    const isRegistered = Boolean(sock?.authState?.creds?.registered);
    const cache = getPhoneCache();
    return sendJson(200, {
      success: true,
      ready: isReady,
      registered: isRegistered,
      user: sock?.user || null,
      cache: cache
    });
  }

  // Disconnect / Reset endpoint: POST /logout or POST /disconnect
  if (method === 'POST' && (url.pathname === '/logout' || url.pathname === '/disconnect')) {
    try {
      await resetAuthAndRestart();
      return sendJson(200, { success: true, message: 'Bot WhatsApp berhasil diputus / di-reset.' });
    } catch (e) {
      return sendJson(500, { success: false, error: e.message });
    }
  }

  // Read JSON body helper
  const readJson = () => new Promise((resolve, reject) => {
    let body = '';
    req.on('data', chunk => {
      body += chunk;
      if (body.length > 1e6) {
        req.destroy();
        reject(new Error('Payload too large'));
      }
    });
    req.on('end', () => {
      try {
        resolve(body ? JSON.parse(body) : {});
      } catch (e) {
        reject(new Error('Invalid JSON'));
      }
    });
    req.on('error', reject);
  });

  // Request Pairing Code endpoint: POST /pair
  if (method === 'POST' && url.pathname === '/pair') {
    try {
      const data = await readJson();
      const phone = data.phone || data.phoneNumber;
      const force = Boolean(data.force);
      if (!phone) {
        return sendJson(400, { success: false, error: 'Parameter "phone" diperlukan' });
      }
      const resPair = await requestPairing(phone, force);
      return sendJson(200, { success: true, ...resPair });
    } catch (e) {
      return sendJson(500, { success: false, error: e.message });
    }
  }

  // Send OTP endpoint: POST /send-otp
  if (method === 'POST' && url.pathname === '/send-otp') {
    try {
      const data = await readJson();
      const phone = normalizePhone(data.phone);
      const code = String(data.code || '').trim();

      if (!phone || phone.length < 9) {
        return sendJson(400, { success: false, error: 'Nomor WhatsApp tidak valid' });
      }
      if (!code) {
        return sendJson(400, { success: false, error: 'Kode OTP tidak boleh kosong' });
      }

      if (!isReady || !sock) {
        return sendJson(503, { success: false, error: 'Bot WhatsApp belum siap / belum terhubung' });
      }

      const jid = `${phone}@s.whatsapp.net`;
      const msgText = data.message || `${code}\n\n is your verification code. For your security, do not share this code`;

      await sock.sendMessage(jid, { text: msgText });
      return sendJson(200, { success: true, message: 'OTP terkirim via WhatsApp' });
    } catch (e) {
      console.error('[WA] Send OTP error:', e);
      return sendJson(500, { success: false, error: e.message || 'Gagal mengirim pesan WhatsApp' });
    }
  }

  return sendJson(404, { success: false, error: 'Endpoint not found' });
});

// Bootstrapping
(async () => {
  await startBot();

  server.listen(PORT, '127.0.0.1', () => {
    console.log(`[WA] HTTP Server running on http://127.0.0.1:${PORT}`);
  });

  // Check CLI arguments for pairing mode: node bot.js --pair 628xxxxxxxx
  const args = process.argv.slice(2);
  const pairIdx = args.indexOf('--pair');
  if (pairIdx !== -1 && args[pairIdx + 1]) {
    const phoneToPair = args[pairIdx + 1];
    setTimeout(async () => {
      try {
        console.log(`[WA] Meminta kode pairing untuk nomor: ${phoneToPair}...`);
        await requestPairing(phoneToPair);
      } catch (err) {
        console.error('[WA] Gagal mendapatkan kode pairing:', err.message);
      }
    }, 3000);
  }
})();
