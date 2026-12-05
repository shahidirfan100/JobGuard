"""Build the install ZIP from the checked-out, tracked runtime files only."""
import hashlib
import re
import subprocess
import sys
from pathlib import Path, PurePosixPath
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

out = Path(sys.argv[1])
out.mkdir(parents=True, exist_ok=True)
files = subprocess.check_output(["git", "ls-files", "-z"]).decode().rstrip("\0").split("\0")
root = {"job-duplicate-check.php", "readme.txt", "uninstall.php"}
folders = {"assets", "includes", "languages", "templates"}
runtime = [p for p in files if p in root or PurePosixPath(p).parts[0] in folders]
assert root.issubset(runtime)
main = Path("job-duplicate-check.php").read_text(encoding="utf-8")
readme = Path("readme.txt").read_text(encoding="utf-8")
version = re.search(r"(?m)^ \* Version:\s+([0-9]+\.[0-9]+\.[0-9]+)$", main)[1]
assert f"define( 'DJP_VERSION', '{version}' );" in main
assert f"Stable tag: {version}\n" in readme and f"= {version} =" in readme
assert re.search(r"(?m)^ \* Plugin Name:\s+JobGuard$", main)
assert readme.startswith("=== JobGuard ===\n")
zip_path = out / f"JobGuard-{version}.zip"
with ZipFile(zip_path, "w") as archive:
    for name in runtime:
        info = ZipInfo("job-duplicate-check/" + name)
        info.compress_type = ZIP_DEFLATED
        data = subprocess.check_output(["git", "show", "HEAD:" + name])
        archive.writestr(info, data)
with ZipFile(zip_path) as archive:
    assert archive.testzip() is None
    assert archive.namelist() == ["job-duplicate-check/" + p for p in runtime]
digest = hashlib.sha256(zip_path.read_bytes()).hexdigest()
(out / "SHA256SUMS.txt").write_text(f"{digest}  {zip_path.name}\n", encoding="ascii")
print(f"{zip_path.name}: {len(runtime)} runtime files, sha256 {digest}")
