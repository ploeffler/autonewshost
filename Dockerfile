# syntax=docker/dockerfile:1
# CPU-Basisimage für den Dauerbetrieb (Dienst aus scripts/service.py). Eine GPU-Variante
# ist ein eigener Auftrag und erst nach technischem Nachweis vorgesehen (#50).
FROM python:3.12-slim-bookworm

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    PIP_DISABLE_PIP_VERSION_CHECK=1 \
    PNH_BIND=0.0.0.0 \
    PNH_PORT=8080

# Dieselben Systempakete wie scripts/install_linux.py und linux-install-smoke.yml.
RUN apt-get update \
 && apt-get install -y --no-install-recommends ffmpeg espeak-ng fonts-dejavu-core \
 && rm -rf /var/lib/apt/lists/*

# Unprivilegierter Benutzer mit fester UID, damit Volumes vorhersagbar gehören.
RUN groupadd --system --gid 10001 pnh \
 && useradd --system --uid 10001 --gid pnh --home-dir /app --shell /usr/sbin/nologin pnh

WORKDIR /app

# Abhängigkeiten zuerst, damit der Layer bei reinen Codeänderungen erhalten bleibt.
# Gleiche Constraints wie in scripts/install_linux.py.
COPY requirements.txt requirements-constraints.txt ./
RUN pip install --no-cache-dir -c requirements-constraints.txt -r requirements.txt Pillow

COPY . .
RUN mkdir -p /app/state /app/out /app/models \
 && chown -R pnh:pnh /app/state /app/out /app/models

USER pnh
EXPOSE 8080

# Ausführung wie unter Linux: derselbe Einstieg, Vordergrund, kein systemd.
CMD ["python3", "/app/scripts/service.py", "run", "--managed", "manual"]

# Gesund, solange der Scheduler seinen Zustand regelmäßig schreibt (scripts/service.py health).
HEALTHCHECK --interval=60s --timeout=10s --start-period=120s --retries=3 \
  CMD ["python3", "/app/scripts/service.py", "health"]
