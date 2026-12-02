# syntax=docker/dockerfile:1.7

FROM node:24.23.0-bookworm-slim AS frontend
WORKDIR /build
COPY package.json package-lock.json vite.config.js tsconfig.json ./
COPY resources ./resources
COPY public ./public
RUN npm ci --no-audit --no-fund && npm run build

FROM nginx:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=frontend /build/public /var/www/html/public
RUN test -f /var/www/html/public/index.php \
    && test -f /var/www/html/public/build/manifest.json \
    && rm -rf /var/www/html/public/hot
HEALTHCHECK --interval=30s --timeout=5s --retries=3 CMD wget -qO- http://127.0.0.1/health/live >/dev/null 2>&1 || exit 1
