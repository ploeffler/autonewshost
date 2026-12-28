# syntax=docker/dockerfile:1
# Caddy mit DNS-Modulen für Let's Encrypt über die DNS-Challenge. Bauen aus dem Wurzelordner:
#   docker build -f docker/caddy/Dockerfile -t ghcr.io/ploeffler/autonewshost-caddy:dev .
FROM --platform=$BUILDPLATFORM caddy:2.11.9-builder AS builder
ARG TARGETOS TARGETARCH
RUN GOOS=$TARGETOS GOARCH=$TARGETARCH xcaddy build v2.11.9 \
	--with github.com/caddy-dns/cloudflare@v0.2.4 \
	--with github.com/caddy-dns/hetzner/v2@v2.0.1 \
	--with github.com/caddy-dns/desec@v1.1.1 \
	--with github.com/caddy-dns/inwx@v0.4.1

FROM caddy:2.11.9-alpine
COPY --from=builder /usr/bin/caddy /usr/bin/caddy
COPY --chmod=755 docker/caddy/caddy-start.sh /usr/local/bin/caddy-start.sh
CMD ["caddy-start.sh"]
