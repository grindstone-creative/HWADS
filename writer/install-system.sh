#!/bin/sh
set -eu
[ "$(id -u)" -eq 0 ] || exit 1
SOURCE=$1
command -v apt-get >/dev/null || { echo 'This installer supports the current Hivertise Writer desktop system.'; exit 1; }
apt-get update
apt-get install -y python3 udisks2 dosfstools fdisk polkitd pkexec zenity python3-gi gir1.2-gtk-3.0 python3-pil python3-qrcode python3-fonttools python3-brotli fonts-dejavu-core
/usr/bin/python3 "$SOURCE/configure_udisks.py" /etc/udisks2/mount_options.conf
systemctl restart udisks2.service
DEST=/opt/hivertise-writer
install -d -m 755 "$DEST" /usr/local/libexec /usr/share/polkit-1/actions
# Copy only application resources, never local settings or credentials.
install -m 644 "$SOURCE/app.py" "$SOURCE/backend.py" "$SOURCE/local_content.py" "$SOURCE/native_render.py" "$DEST/"
cp -R "$SOURCE/runtime" "$DEST/"
chown -R root:root "$DEST"
chmod -R go-w "$DEST"
install -m 755 "$SOURCE/format-helper.py" /usr/local/libexec/hivertise-writer-format
cat > /usr/share/polkit-1/actions/com.hivertise.writer.format.policy <<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE policyconfig PUBLIC "-//freedesktop//DTD PolicyKit Policy Configuration 1.0//EN" "http://www.freedesktop.org/standards/PolicyKit/1/policyconfig.dtd">
<policyconfig><action id="com.hivertise.writer.format"><description>Prepare a removable TV drive</description><message>Prepare a removable drive for Hivertise Writer</message><defaults><allow_any>no</allow_any><allow_inactive>no</allow_inactive><allow_active>yes</allow_active></defaults><annotate key="org.freedesktop.policykit.exec.path">/usr/local/libexec/hivertise-writer-format</annotate></action></policyconfig>
XML
chmod 644 /usr/share/polkit-1/actions/com.hivertise.writer.format.policy

# PCManFM recognizes a link to a system-menu entry as a trusted app shortcut.
install -d -m 755 /usr/local/share/applications
cat > /usr/local/share/applications/usb-writer.desktop <<'DESKTOP'
[Desktop Entry]
Type=Application
Name=USB Writer
Comment=Prepare TV USB drives
Icon=drive-removable-media-usb
Terminal=false
Categories=Utility;
Exec=/usr/bin/python3 /opt/hivertise-writer/app.py
DESKTOP
chmod 644 /usr/local/share/applications/usb-writer.desktop
