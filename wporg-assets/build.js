const sharp = require('sharp');
const fs = require('fs');
const path = require('path');

/* =========================================================================
 * WordPress.org assets for the AI provider plugins, replicating the official
 * "AI Provider for X" directory template EXACTLY (calibrated by pixel-diffing
 * the live official banners):
 *   - background #1E1E1E
 *   - WordPress "W" mark: white on the icon (centred 128,128 r78.86 in 256-space);
 *     a #4B4B4B watermark on the banner (centred 404,244 outer-radius 382).
 *   - the provider's OWN logo inside a white circle badge:
 *       icon   -> bottom-right (centre 182,182 r43, 6px #1E1E1E ring)
 *       banner -> centre-left  (centre 792,270 r100, 6px ring)
 *
 * The provider brand SVGs (assets/images/*.svg) are read at build time and are
 * never modified. They embed as a nested <svg> (faithful viewBox + clipping;
 * safe because they contain only solid fills / no url(#...) refs).
 * ========================================================================= */

const PLUGINS_DIR = path.resolve(__dirname, '..', '..');
const BG = '#1E1E1E';
const WM = '#4B4B4B';

/* Official WordPress mark paths (from the official icon.svg), 128-space,
 * outer circle centred (63.43,63.48) outer-radius ~39.38. */
const WP_CIRCLE = 'M63.3813 24.1033C41.6317 24.1033 24 41.7349 24 63.4846C24 85.2342 41.6317 102.866 63.3813 102.866C85.1309 102.866 102.763 85.2342 102.763 63.4846C102.763 41.7349 85.1309 24.1033 63.3813 24.1033ZM63.3813 26.4662C68.3798 26.4662 73.2274 27.4445 77.7898 29.3741C79.9829 30.3017 82.0984 31.4499 84.0773 32.7869C86.0378 34.1114 87.8815 35.6325 89.5572 37.3087C91.2329 38.9844 92.7545 40.8281 94.079 42.7885C95.4159 44.7675 96.5642 46.883 97.4918 49.076C99.4213 53.6384 100.4 58.486 100.4 63.4846C100.4 68.4831 99.4213 73.3307 97.4918 77.8931C96.5642 80.0861 95.4159 82.2012 94.079 84.1801C92.7545 86.141 91.2329 87.9847 89.5572 89.6605C87.8815 91.3362 86.0378 92.8577 84.0773 94.1822C82.0984 95.5192 79.9829 96.6674 77.7898 97.595C73.2274 99.5246 68.3798 100.503 63.3813 100.503C58.3828 100.503 53.5352 99.5246 48.9728 97.595C46.7797 96.6674 44.6642 95.5192 42.6853 94.1822C40.7248 92.8577 38.8811 91.3362 37.2054 89.6605C35.5297 87.9847 34.0081 86.141 32.6836 84.1801C31.3466 82.2012 30.1984 80.0861 29.2708 77.8931C27.3413 73.3307 26.3629 68.4831 26.3629 63.4846C26.3629 58.486 27.3413 53.6384 29.2708 49.076C30.1984 46.883 31.3466 44.7675 32.6836 42.7885C34.0081 40.8281 35.5297 38.9844 37.2054 37.3087C38.8811 35.6325 40.7248 34.1114 42.6853 32.7869C44.6642 31.4499 46.7797 30.3017 48.9728 29.3741C53.5352 27.4445 58.3828 26.4662 63.3813 26.4662Z';
const WP_W = 'M93.3017 48.0216C93.4454 49.0824 93.5262 50.2205 93.5262 51.4461C93.5262 54.8243 92.8918 58.6234 90.9863 63.3748L80.7878 92.7847C90.7154 87.0119 97.3912 76.285 97.3912 63.9986C97.3912 58.2085 95.9078 52.765 93.3017 48.0216ZM64.5863 66.9117L54.5662 95.9474C57.5588 96.8255 60.7223 97.3042 63.9998 97.3042C67.8883 97.3042 71.6186 96.6349 75.0891 95.4158C74.9999 95.2735 74.9173 95.1222 74.8496 94.9569L64.5863 66.9117ZM86.5419 62.3191C86.5419 58.2019 85.059 55.3521 83.7893 53.1345C82.0965 50.39 80.5089 48.068 80.5089 45.3235C80.5089 42.2624 82.8365 39.4126 86.1164 39.4126C86.2648 39.4126 86.4047 39.4304 86.5489 39.4397C80.6079 34.0107 72.6929 30.6958 63.9998 30.6958C52.3339 30.6958 42.0711 36.6657 36.1005 45.7061C36.8842 45.7309 37.6233 45.7469 38.2493 45.7469C41.7414 45.7469 47.149 45.3235 47.149 45.3235C48.9483 45.2181 49.1606 47.8558 47.3626 48.068C47.3626 48.068 45.5529 48.2792 43.5413 48.3841L55.7002 84.459L63.0086 62.6006L57.8067 48.3841C56.0078 48.2792 54.3047 48.068 54.3047 48.068C52.5044 47.9617 52.7152 45.2181 54.5165 45.3235C54.5165 45.3235 60.0296 45.7469 63.3105 45.7469C66.8022 45.7469 72.2107 45.3235 72.2107 45.3235C74.011 45.2181 74.2228 47.8558 72.4239 48.068C72.4239 48.068 70.6123 48.2792 68.6021 48.3841L80.6695 84.1841L84.1142 73.2975C85.6445 68.5396 86.5419 65.169 86.5419 62.3191ZM30.6085 63.9986C30.6085 77.1805 38.2887 88.5734 49.4282 93.971L33.4996 50.4453C31.6471 54.5868 30.6085 59.1705 30.6085 63.9986Z';

const r = (n) => Math.round(n * 100) / 100;
const esc = (s) => s.replace(/&/g, '&amp;');

function wpMark(fill, cx, cy, R) {
  const s = R / 39.38;
  const tx = cx - 63.43 * s;
  const ty = cy - 63.48 * s;
  return `<g transform="translate(${r(tx)},${r(ty)}) scale(${r(s)})" fill="${fill}"><path d="${WP_CIRCLE}"/><path d="${WP_W}"/></g>`;
}

function loadLogo(absFile) {
  let s = fs.readFileSync(absFile, 'utf8').replace(/<\?xml[^>]*\?>/i, '');
  const open = s.match(/<svg[^>]*>/i)[0];
  const viewBox = open.match(/viewBox="([^"]*)"/i)[1];
  const inner = s.slice(s.indexOf(open) + open.length, s.lastIndexOf('</svg>'));
  return { viewBox, inner };
}
function logoBox(logo, maxW, maxH) {
  const p = logo.viewBox.trim().split(/[ ,]+/).map(Number);
  const a = p[2] / p[3];
  let w = maxW, h = maxW / a;
  if (h > maxH) { h = maxH; w = maxH * a; }
  return { w, h };
}
function placeLogo(logo, x, y, w, h) {
  return `<svg x="${r(x)}" y="${r(y)}" width="${r(w)}" height="${r(h)}" viewBox="${logo.viewBox}" preserveAspectRatio="xMidYMid meet">${logo.inner}</svg>`;
}
/* white circle badge holding the provider logo, with a dark separating ring */
function providerBadge(logo, cx, cy, rad, ring, fit) {
  const { w, h } = logoBox(logo, rad * 2 * fit, rad * 2 * fit);
  return `<circle cx="${cx}" cy="${cy}" r="${rad}" fill="#ffffff" stroke="${BG}" stroke-width="${ring}"/>
  ${placeLogo(logo, cx - w / 2, cy - h / 2, w, h)}`;
}

function iconSVG(cfg, logo) {
  return `<svg xmlns="http://www.w3.org/2000/svg" width="256" height="256" viewBox="0 0 256 256" role="img" aria-label="${esc(cfg.name)}">
  <rect width="256" height="256" fill="${BG}"/>
  ${wpMark('#ffffff', 128, 128, 78.86)}
  ${providerBadge(logo, 182, 182, 43, 6, 0.62)}
</svg>`;
}

function bannerSVG(cfg, logo) {
  return `<svg xmlns="http://www.w3.org/2000/svg" width="1544" height="500" viewBox="0 0 1544 500">
  <rect width="1544" height="500" fill="${BG}"/>
  ${wpMark(WM, 404, 244, 382)}
  ${providerBadge(logo, 792, 270, 100, 6, 0.62)}
</svg>`;
}

const PLUGINS = {
  cloudflare: { out: 'ai-provider-for-cloudflare', logoFile: 'ai-provider-for-cloudflare/assets/images/cloudflare.svg', name: 'AI Provider for Cloudflare' },
  nvidia: { out: 'ai-provider-for-nvidia', logoFile: 'ai-provider-for-nvidia/assets/images/nvidia.svg', name: 'AI Provider for NVIDIA' },
  github: { out: 'ai-provider-for-github', logoFile: 'ai-provider-for-github/assets/images/github.svg', name: 'AI Provider for GitHub' },
};

async function emit(dir, base, svg, sizes) {
  fs.mkdirSync(dir, { recursive: true });
  fs.writeFileSync(path.join(dir, `${base}.svg`), svg.trim() + '\n');
  for (const [w, h, name] of sizes) {
    await sharp(Buffer.from(svg)).resize(w, h).png({ compressionLevel: 9 }).toFile(path.join(dir, name));
  }
}

(async () => {
  for (const key of Object.keys(PLUGINS)) {
    const cfg = PLUGINS[key];
    const logo = loadLogo(path.join(PLUGINS_DIR, cfg.logoFile));
    const dir = path.join(PLUGINS_DIR, cfg.out, 'wporg-assets');
    await emit(dir, 'icon', iconSVG(cfg, logo), [[256, 256, 'icon-256x256.png'], [128, 128, 'icon-128x128.png']]);
    await emit(dir, 'banner', bannerSVG(cfg, logo), [[1544, 500, 'banner-1544x500.png'], [772, 250, 'banner-772x250.png']]);
    console.log('  generated', path.relative(PLUGINS_DIR, dir));
  }
  console.log('Done.');
})();
