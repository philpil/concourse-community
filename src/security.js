import { randomBytes, createHash, scrypt, timingSafeEqual } from 'node:crypto';
import { promisify } from 'node:util';
const derive = promisify(scrypt);
export const randomToken = () => randomBytes(32).toString('base64url');
export const digest = (value) => createHash('sha256').update(value).digest('hex');
export class HttpError extends Error { constructor(status, message) { super(message); this.status = status; } }
export const demand = (condition, status, message) => { if (!condition) throw new HttpError(status, message); };

/** Memory-hard password hashes with individual salts; no password is logged or stored as text. */
export async function hashPassword(password) {
  demand(typeof password === 'string' && password.length >= 12 && password.length <= 128, 400, 'Use a password between 12 and 128 characters.');
  const salt = randomBytes(16).toString('hex');
  const key = await derive(password, salt, 64, { N: 32768, r: 8, p: 1, maxmem: 64 * 1024 * 1024 });
  return `scrypt$${salt}$${key.toString('hex')}`;
}
export async function verifyPassword(password, hash) {
  const [, salt, stored] = (hash || '').split('$');
  // Invalid accounts perform equivalent work to avoid a cheap account-existence timing oracle.
  const key = await derive(String(password).slice(0, 128), salt || '00000000000000000000000000000000', 64, { N: 32768, r: 8, p: 1, maxmem: 64 * 1024 * 1024 });
  return Boolean(stored && timingSafeEqual(key, Buffer.from(stored, 'hex')));
}
export function text(value, name, max = 200, min = 1) {
  demand(typeof value === 'string', 400, `${name} is required.`);
  const cleaned = value.trim();
  demand(cleaned.length >= min && cleaned.length <= max, 400, `${name} must be ${min}–${max} characters.`);
  return cleaned;
}
export function integer(value, name = 'ID', min = 1, max = Number.MAX_SAFE_INTEGER) {
  const number = Number(value);
  demand(Number.isSafeInteger(number) && number >= min && number <= max, 400, `Invalid ${name}.`);
  return number;
}
export const publicUser = (user) => user && ({ id: user.id, username: user.username, role: user.role, bio: user.bio, location: user.location, color: user.color, created_at: user.created_at });

/** Bounded in-process limiter. A shared rate-limit store is needed for multiple server instances. */
export function createLimiter() {
  const entries = new Map();
  return (key, limit, windowMs = 60_000) => {
    const time = Date.now();
    if (entries.size > 20_000) for (const [k, v] of entries) if (v.until < time) entries.delete(k);
    demand(entries.size <= 25_000 || entries.has(key), 429, 'Server busy. Try again shortly.');
    let entry = entries.get(key);
    if (!entry || entry.until < time) { entry = { count: 0, until: time + windowMs }; entries.set(key, entry); }
    demand(++entry.count <= limit, 429, 'Too many requests. Please try again shortly.');
  };
}

/** Allow only passive image/file formats, validated independently of browser-supplied MIME. */
export function validateUpload(input) {
  const name = text(input.name, 'Filename', 160).replace(/[^\p{L}\p{N}._ -]/gu, '_');
  demand(typeof input.base64 === 'string' && /^[A-Za-z0-9+/]*={0,2}$/.test(input.base64), 400, 'Invalid file encoding.');
  const bytes = Buffer.from(input.base64, 'base64');
  demand(bytes.length > 0 && bytes.length <= 8 * 1024 * 1024, 400, 'Files must be between 1 byte and 8 MB.');
  const hex = bytes.subarray(0, 12).toString('hex');
  let mime;
  if (/^89504e470d0a1a0a/.test(hex)) mime = 'image/png';
  else if (/^ffd8ff/.test(hex)) mime = 'image/jpeg';
  else if (/^474946383[79]61/.test(hex)) mime = 'image/gif';
  else if (bytes.subarray(0, 4).toString() === 'RIFF' && bytes.subarray(8, 12).toString() === 'WEBP') mime = 'image/webp';
  else if (bytes.subarray(0, 5).toString() === '%PDF-') mime = 'application/pdf';
  else if (/^504b0304/.test(hex)) mime = 'application/zip';
  else if (/\.txt$/i.test(name) && !bytes.includes(0)) mime = 'text/plain';
  demand(mime, 400, 'Supported files: PNG, JPG, GIF, WebP, PDF, ZIP and TXT.');
  return { name, bytes, mime, size: bytes.length };
}
