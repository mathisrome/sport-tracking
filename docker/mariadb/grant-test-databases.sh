#!/bin/sh
# Mounted by compose.override.yaml (dev, CI), run once when the database volume is created: the app
# user may create the test databases (<db>_test, <db>_test<N> with .github/ci/parallel-tests.sh, Infection).
echo "GRANT ALL PRIVILEGES ON \`${MARIADB_DATABASE}\\_test%\`.* TO '${MARIADB_USER}'@'%';" | docker_process_sql
