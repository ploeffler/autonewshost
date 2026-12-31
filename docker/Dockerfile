# syntax=docker/dockerfile:1
# WordPress mit autonewshost und Blocksy. Bauen aus dem Wurzelordner des Repositorys:
#   docker build -f docker/Dockerfile -t ghcr.io/ploeffler/autonewshost:dev .
# Was ins Image darf, steht in docker/Dockerfile.dockerignore. Die letzte Stufe installiert FFmpeg und
# Piper: Für arm64 auf einem amd64-Rechner braucht der Bau deshalb eine Emulation (QEMU).
# Weitere Stimmen über Deutsch und Englisch hinaus: --build-arg ANH_VOICES="fr es"
FROM --platform=$BUILDPLATFORM wordpress:cli-php8.3 AS files
USER root
ARG BLOCKSY_VERSION=2.1.66
ADD --checksum=sha256:cb020395c2c1f97c87d51f8218cf622fea8ca872a46e0480175aef1bf8fc0e8e \
	https://downloads.wordpress.org/theme/blocksy.${BLOCKSY_VERSION}.zip /tmp/blocksy.zip
RUN mkdir -p /out/themes && unzip -q /tmp/blocksy.zip -d /out/themes && test -f /out/themes/blocksy/style.css
# Gleicher Inhalt wie autonewshost.zip aus bin/build-release.sh.
COPY plugin/autonewshost /out/plugins/autonewshost
COPY worker /out/plugins/autonewshost/worker
COPY LICENSE /out/plugins/autonewshost/LICENSE

FROM wordpress:php8.3-apache
# Vor dem Plugin, damit dessen Änderungen diese große Schicht nicht neu bauen. Versionen und
# Prüfsummen von Piper und den Stimmen stehen nur in worker/install.py.
ARG ANH_VOICES=""
COPY worker/install.py /tmp/anh-install.py
RUN set -eux; \
	apt-get update; \
	apt-get install -y --no-install-recommends ffmpeg fonts-dejavu-core python3-venv; \
	ANH_HOME=/opt/anh-render python3 -I /tmp/anh-install.py $ANH_VOICES; \
	ln -s /opt/anh-render/venv/bin/piper /usr/local/bin/piper; \
	rm -rf /tmp/anh-install.py /root/.cache /var/lib/apt/lists/*
COPY --from=files /usr/local/bin/wp /usr/local/lib/wp-cli.phar
COPY --from=files /out /usr/src/autonewshost
COPY docker/image/stack.php docker/image/loopback.php docker/image/newsdesk-due.php docker/image/permalinks.php /usr/local/share/autonewshost/
COPY docker/image/php.ini /usr/local/etc/php/conf.d/zz-autonewshost.ini
COPY --chmod=755 docker/image/wp docker/image/anh-stack /usr/local/bin/

# wp-config.php des WordPress-Images führt diese Zeile bei jedem Aufruf aus, auch auf älteren Volumes.
ENV WORDPRESS_CONFIG_EXTRA="require '/usr/local/share/autonewshost/stack.php';"

ENTRYPOINT ["anh-stack"]
CMD ["web"]
