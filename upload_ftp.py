import datetime
import ftplib
import os
import subprocess
import sys
from zoneinfo import ZoneInfo


def _check_deploy_hours():
    if os.environ.get("ALLOW_WORK_HOURS_DEPLOY") in ("1", "true"):
        return
    now = datetime.datetime.now(ZoneInfo("Europe/Oslo"))
    total_minutes = now.hour * 60 + now.minute
    if now.weekday() < 5 and (8 * 60 <= total_minutes <= 15 * 60 + 30):
        sys.exit(
            f"Tidssperre: FTP-opplasting er blokkert i arbeidstiden (man-fre 08:00-15:30 Europe/Oslo). "
            f"Nå er kl. {now.strftime('%H:%M')}. Sett ALLOW_WORK_HOURS_DEPLOY=1 for å overstyre."
        )


_check_deploy_hours()

# FTP Settings
FTP_HOST = "voxcuriosa.no"
FTP_USER = "cpjvfkip"
# Password is read from the macOS Keychain (never stored in git).
# Store/update it with:
#   security add-generic-password -a cpjvfkip -s voxcuriosa-ftp -w 'NEW_PASSWORD' -U
def _read_ftp_password():
    env_pw = os.environ.get("VOXCURIOSA_FTP_PASS")
    if env_pw:
        return env_pw
    try:
        result = subprocess.run(
            ["security", "find-generic-password", "-a", FTP_USER, "-s", "voxcuriosa-ftp", "-w"],
            capture_output=True, text=True
        )
    except FileNotFoundError:
        sys.exit("VOXCURIOSA_FTP_PASS is not set and macOS Keychain ('security') is unavailable.")
    if result.returncode != 0:
        sys.exit("FTP password not found in Keychain (service: voxcuriosa-ftp).")
    return result.stdout.strip()

FTP_PASS = _read_ftp_password()
REMOTE_DIR_BASE = "public_html" 

def upload_path(local_path, remote_path, ftp):
    """Uploads a file or directory recursively."""
    if os.path.isfile(local_path):
        try:
            with open(local_path, "rb") as f:
                print(f"Uploading {local_path} to {remote_path}...")
                ftp.storbinary(f"STOR {remote_path}", f)
        except Exception as e:
            print(f"Failed to upload {local_path}: {e}")
            
    elif os.path.isdir(local_path):
        try:
            ftp.mkd(remote_path)
            print(f"Created directory {remote_path}")
        except:
            pass # Directory likely exists
        
        for item in os.listdir(local_path):
            if item in ["data.json", "backup"]:
                print(f"Skipping {item} (Excluded from FTP)")
                continue
            local_item = os.path.join(local_path, item)
            remote_item = f"{remote_path}/{item}"
            upload_path(local_item, remote_item, ftp)

if __name__ == "__main__":
    local_target = "index.html"
    remote_subdir = "" 

    if len(sys.argv) > 1:
        local_target = sys.argv[1]
    
    if len(sys.argv) > 2:
        remote_subdir = sys.argv[2]

    try:
        print(f"Connecting to {FTP_HOST}...")
        ftp = ftplib.FTP(FTP_HOST)
        ftp.login(FTP_USER, FTP_PASS)
        print("Login successful.")

        base_remote = f"{REMOTE_DIR_BASE}/{remote_subdir}".strip("/")
        
        # If local_target ends with a slash or is '.', upload contents directly
        # Otherwise, create the directory on remote
        if os.path.isdir(local_target):
             if local_target.endswith('/') or local_target.endswith('\\') or local_target == '.':
                 final_remote = base_remote
             else:
                 final_remote = f"{base_remote}/{os.path.basename(local_target)}".strip("/")
             upload_path(local_target, final_remote, ftp)
        else:
             final_remote = f"{base_remote}/{os.path.basename(local_target)}".strip("/")
             upload_path(local_target, final_remote, ftp)

        print("Operation complete.")
        ftp.quit()
    except Exception as e:
        print(f"FTP Error: {e}")
