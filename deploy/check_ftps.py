from ftplib import FTP_TLS, error_perm, all_errors
from pathlib import Path, PurePosixPath
import os
import ssl
from urllib.parse import urlsplit


def check_manifest():
    root = Path(__file__).resolve().parents[1]
    lines = (root / "deploy/frontend-update.txt").read_text().splitlines()
    files = [line.strip() for line in lines if line.strip() and not line.startswith("#")]
    if not files or len(files) != len(set(files)):
        raise SystemExit("The FTP update list is empty or contains duplicate paths.")
    for name in files:
        path = PurePosixPath(name)
        if path.is_absolute() or ".." in path.parts or path.suffix not in (".html", ".css", ".js"):
            raise SystemExit(f"Unexpected FTP update path: {name}")
        if not (root / "public_html" / name).is_file():
            raise SystemExit(f"Missing FTP update file: {name}")
    print(f"Verified {len(files)} frontend files in the FTP update list.", flush=True)


def find_site_root(ftp, requested):
    start = ftp.pwd()
    candidates = [requested] if requested else ["public_html", "domains/battleasia.gg/public_html", "."]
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


def main():
    check_manifest()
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
            ftp.connect(address.hostname, address.port or 21)
            phase = "verify TLS"
            ftp.auth()
            phase = "log in"
            ftp.login(username, password)
            ftp.prot_p()
            print("FTPS authentication succeeded.", flush=True)
            phase = "check the web root"
            find_site_root(ftp, os.environ.get("FTP_REMOTE_DIR", "").strip())
            print("BattleAsia web root confirmed. No files were uploaded or deleted.")
    except ssl.SSLCertVerificationError:
        raise SystemExit("TLS certificate verification failed before login. Use a certificate-matching FTP hostname from Hostinger.") from None
    except all_errors as error:
        code = str(error)[:3]
        detail = f" FTP status {code}." if isinstance(error, error_perm) and code.isdigit() else ""
        raise SystemExit(f"Could not {phase} with the FTP server.{detail}") from None


if __name__ == "__main__":
    main()
