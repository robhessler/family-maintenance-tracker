# Dependency and licence inventory

## Shipped with the app (self-hosted, no CDN)

| Package | Version | Licence | Location | Integrity (npm sha512) |
|---|---|---|---|---|
| Alpine.js CSP build (`@alpinejs/csp`) | 3.17.6 | MIT | `public/assets/vendor/alpine-csp-3.17.6/alpine-csp.min.js` (= `dist/cdn.min.js`) | QK16UCE0RKyjeq2adGJkXsnDJ86hMensjw93+BybnEgcUz4dMy+e0lhucWjCZpNoKqfiyUBqYHckwVMOCanNuQ== |
| Bootstrap | 5.3.9 | MIT | `public/assets/vendor/bootstrap-5.3.9/` | 20cU0rcfw8WdxtVbmfU+xT2EjvVTw9Ror/h1Qvd7DXCujRg8OO9mdBCsmTHdJFf3BuadmBNJtgIuUXsBqSkk/w== |
| Bootstrap Icons | 1.13.2 | MIT | `public/assets/vendor/bootstrap-icons-1.13.2/` | fAU1Ly3dH7hwRg+CB8EZ0Vl0fF80zgXHeUVJyfUOKzoURr+TbwISbCW5tKUoQLERaWYG2emTCybcPbD96hdD1A== |

Tarballs were downloaded from registry.npmjs.org and checked against these hashes before extraction. Files are copied unmodified (Bootstrap's `sourceMappingURL` comments point at map files that are not shipped; harmless).

## PHP runtime dependencies

Installed by Composer from `composer.lock` and shipped inside deploys and release ZIPs, so the host never runs Composer.

| Package | Version | Licence | Used for |
|---|---|---|---|
| chillerlan/php-qrcode | 6.0.1 | MIT / Apache-2.0 | TOTP setup QR code (SVG, rendered locally) |
| chillerlan/php-settings-container | 3.3.0 | MIT | dependency of php-qrcode |
| phpmailer/phpmailer | 7.5.0 | LGPL-2.1 | SMTP sending |

TOTP itself is in-house (D-020).

## Development only

| Package | Version | Licence |
|---|---|---|
| phpunit/phpunit | 12.x (see composer.lock) | BSD-3-Clause |

## CI

| Action | Pinned commit | Tag |
|---|---|---|
| actions/checkout | 3d3c42e5aac5ba805825da76410c181273ba90b1 | v7.0.1 |
| shivammathur/setup-php | 4424c9aab975b57bd706ee5a39c6b4334d6e4f60 | 2.40.0 |
| actions/upload-artifact | cf430e030ddbb5b0abf93d22962f4752f3646cd9 | v7.0.2 |
