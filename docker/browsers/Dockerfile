# The two browsers of the browser tests (tests/Browser/), driven over WebDriver by Panther from the php
# container: Chromium by chromedriver on 9515, and WebKitGTK, the engine of an iPhone's Safari, by
# WebKitWebDriver on 4444. Debian's packages: a driver always comes with the browser of its version.
FROM debian:trixie-slim

# hadolint ignore=DL3008
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		chromium \
		chromium-driver \
		curl \
		fonts-liberation \
		fonts-noto-color-emoji \
		tini \
		webkit2gtk-driver \
		xauth \
		xvfb \
	&& rm -rf /var/lib/apt/lists/* \
	&& useradd --create-home browser

COPY start.sh /usr/local/bin/start-browsers

USER browser

HEALTHCHECK --interval=2s --timeout=3s --retries=30 CMD curl -fsS http://localhost:9515/status && curl -fsS http://localhost:4444/status

ENTRYPOINT ["tini", "--", "start-browsers"]
