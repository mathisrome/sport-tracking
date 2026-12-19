# Base of the php image in a cloud session (stack.sh): the Dockerfile's one, trusting the session
# proxy's certificate and its full bundle (the containers' traffic goes through another TLS
# interception: composer, git, curl, the app's HTTPS calls), reading Debian over HTTPS (the only
# protocol the proxy accepts) and sending pecl through the proxy (it ignores https_proxy).
ARG BASE
FROM ${BASE}
ARG PROXY
COPY agent-proxy-ca.crt /usr/local/share/ca-certificates/agent-proxy.crt
COPY ca-bundle.crt /usr/local/share/ca-certificates/session-ca-bundle.crt
RUN update-ca-certificates \
    && sed -i 's#http://#https://#' /etc/apt/sources.list.d/debian.sources \
    && pear config-set http_proxy "${PROXY}" system
