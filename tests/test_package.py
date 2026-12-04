import base64
import io
import tarfile
import hashlib
from pathlib import Path
import unittest
import xml.etree.ElementTree as ET


class PackageTest(unittest.TestCase):
    def test_offline_install_matches_source(self):
        root = Path(__file__).resolve().parents[1]
        manifest = ET.parse(root / "dist/ssh-access.plg").getroot()
        archive, install, remove = manifest.findall("FILE")
        payload = base64.b64decode(archive.findtext("INLINE"))
        version = manifest.attrib["version"]
        self.assertEqual(payload, (root / f"dist/ssh-access-{version}.tar.gz").read_bytes())
        with tarfile.open(fileobj=io.BytesIO(payload), mode="r:gz") as tar:
            self.assertEqual(set(tar.getnames()), {"ssh-access", "SSHAccess.page", "save.php", "dotfile-io.php"})
            for item in tar:
                self.assertEqual(tar.extractfile(item).read(), (root / "src" / item.name).read_bytes())
        checksum = hashlib.sha256(payload).hexdigest()
        self.assertEqual(archive.findtext("SHA256"), checksum)
        self.assertIn(checksum, install.findtext("INLINE"))
        for script in [install, remove]:
            installed = script.findtext("INLINE").strip() + "\n"
            self.assertEqual(hashlib.sha256(installed.encode()).hexdigest(), script.findtext("SHA256"))


if __name__ == "__main__":
    unittest.main()
