#!/bin/sh
# Both drivers, reachable from the other containers of the stack; the container stops with either.
set -eu

# WebKitGTK has no headless mode: it draws on a virtual screen, whose lock outlives a container
# stopped then started again.
rm -f /tmp/.X99-lock
# Without a window manager, the window under the pointer has the focus, and the pointer stays at the centre of the
# screen: that centre has to be inside a phone's window too, or the page never matches :focus. A wider window works.
Xvfb :99 -screen 0 600x1200x24 -nolisten tcp &
export DISPLAY=:99

# Both answer the name `browsers` only, never a web page: OrbStack gives this container a name the host's browser resolves.
chromedriver --port=9515 --allowed-ips= --allowed-origins=browsers &
chromedriver=$!
WebKitWebDriver --host=all --allow-hosts=browsers,localhost --port=4444 &
webkit=$!

while kill -0 "$chromedriver" 2>/dev/null && kill -0 "$webkit" 2>/dev/null; do
    sleep 1
done
exit 1
