from ftplib import FTP_TLS, error_perm, all_errors
from io import BytesIO
from pathlib import Path, PurePosixPath
import hashlib
import os
import ssl
from urllib.parse import urlsplit
from uuid import uuid4


HOSTINGER_IP = "89.117.157.100"
HOSTINGER_TLS_IDENTITY = "hstgr.io"


def check_manifest():
    root = Path(__file__).resolve().parents[1]
    lines = (root / "deploy/frontend-update.txt").read_text().splitlines()
    files = [line.strip() for line in lines if line.strip() and not line.startswith("#")]
    if not files or len(files) != len(set(files)):
        raise SystemExit("The FTP update list is empty or contains duplicate paths.")
    for name in files:
        path = PurePosixPath(name)
        if path.is_absolute() or ".." in path.parts or name not in ('shop/logo/logo.jpg', 'admin/logo/logo.jpg') and path.suffix not in (".html", ".css", ".js", ".webp", ".png", ".ico", ".svg"):
            raise SystemExit(f"Unexpected FTP update path: {name}")
        if not (root / "public_html" / name).is_file():
            raise SystemExit(f"Missing FTP update file: {name}")
    print(f"Verified {len(files)} frontend files in the FTP update list.", flush=True)
    return root / "public_html", files


def find_site_root(ftp, requested):
    start = ftp.pwd()
    candidates = [requested] if requested else ["domains/battleasia.gg/public_html", "public_html", "."]
    for candidate in candidates:
        try:
            ftp.cwd(start)
            ftp.cwd(candidate)
            ftp.voidcmd("TYPE I")
            if ftp.size("index.html") and ftp.size("shop/index.html") and ftp.size("admin/index.html"):
                return
        except error_perm:
            continue
    raise SystemExit("Login worked, but the BattleAsia web root could not be confirmed. Check FTP_REMOTE_DIR.")


def read_file(ftp, name):
    buffer = BytesIO()
    ftp.retrbinary(f"RETR {name}", buffer.write)
    return buffer.getvalue()


def stage_file(ftp, name, contents):
    ftp.storbinary(f"STOR {name}", BytesIO(contents))
    if read_file(ftp, name) != contents:
        raise RuntimeError("Uploaded bytes did not match the local package.")


# Optional, version-guarded API update outside public_html.
API_BASE = {
    "laravel/app/Http/Controllers/Api/Admin/DashboardController.php": "9cc6f205ff15dd1fdecb08f8b4662e89c4d17c49b838fb2bd1bedd2531832cf3",
    "laravel/app/Http/Controllers/Api/GamesController.php": "98a7e21298812a5405e3656299e1858280f5356ecb43217105d440218bae02cd",
    "laravel/app/Support/M06/Timeline.php": "dbacf67e9c0540cd5a88c9ebe6fc2ce44ee3a092415de564daac4c0e03db137b",
}


def publish_api(ftp, root):
    origin = ftp.pwd()
    try:
        try:
            ftp.cwd("..")
        except error_perm:
            raise SystemExit("FTP account cannot access the parent of public_html.") from None
        if ftp.pwd() == origin:
            raise SystemExit("FTP account is rooted at public_html. Laravel is outside the FTP account.")
        payload = {name: (root.parent / name).read_bytes() for name in API_BASE}
        backup = {}
        try:
            ftp.cwd("laravel")
        except error_perm:
            raise SystemExit("The Laravel directory beside public_html is not accessible.") from None
        for name in API_BASE:
            try:
                backup[name] = read_file(ftp, name.removeprefix("laravel/"))
            except error_perm:
                raise SystemExit(f"Cannot read {name}; no API files changed.") from None
        ftp.cwd("..")
        for name, contents in backup.items():
            normalize = lambda data: data.replace(b"\r\n", b"\n").rstrip()
            if normalize(contents) == normalize(payload[name]):
                payload[name] = contents
            elif hashlib.sha256(normalize(contents)).hexdigest() != API_BASE[name]:
                raise SystemExit(f"Unexpected server version; API not changed: {name}")
        replace_verified(ftp, list(payload), payload, backup, "API")
    finally:
        ftp.cwd(origin)


def publish(ftp, root, files):
    payload = {name: (root / name).read_bytes() for name in files}
    directories = {PurePosixPath(name).parent.as_posix() for name in files}
    existing = {directory: {PurePosixPath(entry).name for entry in ftp.nlst(directory)}
                for directory in directories}
    backup = {}
    for name in files:
        path = PurePosixPath(name)
        if path.name in existing[path.parent.as_posix()]:
            backup[name] = read_file(ftp, name)

    # Only the host's existing public frontend HTML can satisfy these checks.
    for name in ("index.html", "shop/index.html", "admin/index.html"):
        current = backup.get(name, b"") if name in files else read_file(ftp, name)
        if b"battleasia" not in current.lower():
            raise SystemExit(f"Refusing to replace an unrecognized live entry point: {name}")

    replace_verified(ftp, files, payload, backup, "frontend")


def replace_verified(ftp, files, payload, backup, label):
    changed = [name for name in files if backup.get(name) != payload[name]]
    suffix = uuid4().hex
    staged = {name: f"{name}.upload-{suffix}" for name in changed}
    temporary = []
    replaced = []
    try:
        for name in changed:
            temporary.append(staged[name])
            stage_file(ftp, staged[name], payload[name])

        for name in changed:
            ftp.rename(staged[name], name)
            replaced.append(name)
            temporary.remove(staged[name])

        for name in files:
            if read_file(ftp, name) != payload[name]:
                raise RuntimeError(f"Deployed content differs for {name}.")
    except (RuntimeError, *all_errors):
        failed = []
        for name in reversed(replaced):
            try:
                if name in backup:
                    restore = f"{name}.restore-{suffix}"
                    temporary.append(restore)
                    stage_file(ftp, restore, backup[name])
                    ftp.rename(restore, name)
                    temporary.remove(restore)
                else:
                    ftp.delete(name)
            except (RuntimeError, *all_errors):
                failed.append(name)
        if failed:
            print("Rollback requires attention for: " + ", ".join(failed), flush=True)
        else:
            print("Any replaced paths were rolled back.", flush=True)
        raise SystemExit("File publish failed.") from None
    finally:
        for name in temporary:
            try:
                ftp.delete(name)
            except all_errors:
                print(f"Temporary upload may need cleanup: {name}", flush=True)
    print(f"Published {len(changed)} changed files and verified all {len(files)} {label} files on Hostinger.", flush=True)


def publish_signin(ftp, root):
    index = "shop/index.html"
    original = read_file(ftp, index)
    old = "shop/assets/SignIn-player-account.js"
    digest = hashlib.sha256(read_file(ftp, old).replace(b"\r\n", b"\n")).hexdigest()
    if digest != "789de1eaf8bdbc0ec69462645288781cc3e14394ef597a74fac3050fe060ad46":
        raise SystemExit("Unexpected sign-in baseline")
    payload = {}
    backup = {index: original}
    for path in [old, "shop/assets/shop-signin.css"]:
        content = (root / path).read_bytes()
        suffix = hashlib.sha256(content).hexdigest()[:12]
        name = str(PurePosixPath(path).with_suffix("." + suffix + PurePosixPath(path).suffix))
        payload[name] = content
        try:
            backup[name] = read_file(ftp, name)
        except error_perm as exc:
            if not str(exc).startswith("550"):
                raise
    js, css = [("/" + name[5:]).encode() for name in payload]
    if js in original and css in original:
        updated = original
    else:
        if original.count(b"/assets/SignIn-player-account.js") != 3 or original.count(b"</head>") != 1:
            raise SystemExit("Unexpected Shop index")
        updated = original.replace(b"/assets/SignIn-player-account.js", js)
        updated = updated.replace(b"</head>", b'<link rel="stylesheet" href="' + css + b'">\n</head>')
    payload[index] = updated
    replace_verified(ftp, list(payload), payload, backup, "shop sign-in")


def main():
    root, files = check_manifest()
    host = os.environ.get("FTP_HOST", "").strip()
    username = os.environ.get("FTP_USERNAME", "")
    password = os.environ.get("FTP_PASSWORD", "")
    if not host or not username or not password:
        raise SystemExit("One or more required FTP Secrets are missing.")
    address = urlsplit(host if "://" in host else "//" + host)
    if (address.scheme not in ("", "ftp", "ftps") or not address.hostname
            or address.username is not None or address.path not in ("", "/")
            or address.query or address.fragment):
        raise SystemExit("Set FTP_HOST to the FTP server hostname or IP address.")

    phase = "connect"
    try:
        with FTP_TLS(context=ssl.create_default_context(), timeout=20) as ftp:
            if address.hostname not in (HOSTINGER_IP, "battleasia.gg", "ftp.battleasia.gg"):
                raise SystemExit("FTP_HOST must match the BattleAsia Hostinger endpoint shown in hPanel.")
            if address.port not in (None, 21):
                raise SystemExit("Use the FTP account's port 21 for this FTPS workflow.")
            ftp.connect(HOSTINGER_IP, 21)
            # The hPanel IP and the provider certificate use different names.
            # Keep the TCP destination fixed and verify Hostinger's advertised
            # certificate identity on both the control and data connections.
            ftp.host = HOSTINGER_TLS_IDENTITY
            phase = "verify TLS"
            ftp.auth()
            phase = "log in"
            ftp.login(username, password)
            ftp.prot_p()
            print("FTPS authentication succeeded.", flush=True)
            phase = "check the web root"
            find_site_root(ftp, os.environ.get("FTP_REMOTE_DIR", "").strip())
            if b"battleasia" not in read_file(ftp, "index.html").lower():
                raise SystemExit("The selected server folder does not contain the BattleAsia player entry point.")
            if os.environ.get("UPLOAD_SIGNIN") == "true":
                phase = "publish standalone sign-in"
                publish_signin(ftp, root)
                return
            if os.environ.get("UPLOAD_FRONTEND") == "true":
                phase = "publish the frontend"
                publish(ftp, root, files)
            if os.environ.get("UPLOAD_API") == "true":
                phase = "verify and publish API files"
                publish_api(ftp, root)
            elif os.environ.get("UPLOAD_FRONTEND") != "true":
                print("BattleAsia web root confirmed. No files were uploaded or deleted.")
    except ssl.SSLCertVerificationError:
        raise SystemExit("TLS certificate verification failed before login. Use a certificate-matching FTP hostname from Hostinger.") from None
    except all_errors as error:
        code = str(error)[:3]
        detail = f" FTP status {code}." if isinstance(error, error_perm) and code.isdigit() else ""
        raise SystemExit(f"Could not {phase} with the FTP server.{detail}") from None


if __name__ == "__main__":
    main()
