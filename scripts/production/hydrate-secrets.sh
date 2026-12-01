#!/usr/bin/env bash
set -euo pipefail

root="${MAE_STORM_DESIGN_ROOT:-/var/lib/shared/mae-storm-design}"
project="${DESIGN_PROJECT_ID:?DESIGN_PROJECT_ID is required}"
umask 077
gcloud secrets versions access latest --project="$project" --secret=mae-storm-design-production |
python3 -c '
import json
import os
from pathlib import Path
import re
import sys
import tempfile

directory = Path(sys.argv[1])
values = json.load(sys.stdin)
passwords = ("db_password", "db_root_password", "admin_password")
salts = ("AUTH_KEY", "SECURE_AUTH_KEY", "LOGGED_IN_KEY", "NONCE_KEY",
         "AUTH_SALT", "SECURE_AUTH_SALT", "LOGGED_IN_SALT", "NONCE_SALT")
patterns = {key: r"[a-zA-Z0-9_-]{24,128}" for key in passwords + salts}
patterns.update(admin_user=r"[a-zA-Z0-9_.-]{1,60}", admin_email=r"[a-zA-Z0-9_.+%-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}")
mailgun = {
    "mailgun_region": r"(us|eu)",
    "mailgun_user": r"[!#-\x26(-\x5b\x5d-~]{1,256}",
    "mailgun_password": r"[!#-\x26(-\x5b\x5d-~]{1,256}",
}
if isinstance(values, dict) and set(values) & set(mailgun):
    patterns.update(mailgun)
if not isinstance(values, dict) or set(values) != set(patterns):
    sys.exit("Unexpected keys in Design secret.")
for key, pattern in patterns.items():
    if not isinstance(values[key], str) or not re.fullmatch(pattern, values[key]):
        sys.exit(f"Invalid value for Design secret field {key}.")
if len({values[key] for key in passwords + salts}) != len(passwords + salts):
    sys.exit("Design passwords and salts must each differ.")

files = {
    "database.env": {
        "MARIADB_DATABASE": "wordpress", "MARIADB_USER": "wordpress",
        "MARIADB_PASSWORD": values["db_password"], "MARIADB_ROOT_PASSWORD": values["db_root_password"],
    },
    "wordpress.env": {
        "WORDPRESS_DB_HOST": "mae-storm-design-db",
        "WORDPRESS_DB_NAME": "wordpress", "WORDPRESS_DB_USER": "wordpress",
        "WORDPRESS_DB_PASSWORD": values["db_password"],
        "MAE_STORM_DESIGN_SITE_URL": "https://maestormdesign.com",
        **{"MAE_STORM_DESIGN_" + key.upper(): values[key] for key in ("admin_user", "admin_email", "admin_password")},
        **{"WORDPRESS_" + key: values[key] for key in salts},
        **{"MAE_STORM_DESIGN_" + key.upper(): values[key] for key in mailgun if key in values},
    },
}
with tempfile.TemporaryDirectory(dir=directory) as staging:
    for name, contents in files.items():
        (Path(staging) / name).write_text("".join(f"{key}={value}\n" for key, value in contents.items()))
    for name in files:
        os.replace(Path(staging) / name, directory / name)
' "$root/runtime"
