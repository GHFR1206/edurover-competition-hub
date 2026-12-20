"""Check the linked Mind+ app after objcopy, before sending it to the board."""
from pathlib import Path
import hashlib,os,re,sys
root=Path(__file__).resolve().parent
def dashboard(b):
 import zlib
 for match in re.finditer(b'\x1f\x8b\x08',b):
  try:
   dec=zlib.decompressobj(31)
   html=dec.decompress(b[match.start():],262144)
   if dec.eof and b'id="lessonRoute"' in html and b'function paintTheme' in html:return html
  except zlib.error:pass
 raise ValueError('Dashboard gzip tidak lengkap.')
def verify(b,tag,profile=""):
 if profile and "PartitionScheme=app3M_fat9M_16MB" not in profile.split(","):raise ValueError("Pilih 16M Flash (3MB APP/9.9MB FATFS).")
 limit=3145728
 if b"/mascot.webp" not in b or b"WEBPVP8L" not in b:raise ValueError("Maskot tidak lengkap.")
 dashboard(b)
 if not (1000000<len(b)<=limit and b[0]==233 and b[3]>>4==4 and hashlib.sha256(b[:-32]).digest()==b[-32:]):
  raise ValueError('Aplikasi ESP32-S3 16 MB tidak lengkap atau checksum salah.')
 if not re.fullmatch('AUTO2823-[0-9a-f]{12}',tag) or tag.encode() not in b:
  raise ValueError('Firmware tidak cocok dengan proyek Belajar. Jangan unggah.')
def main():
 target=Path(os.environ['LOCALAPPDATA'])/'mind+/cache/tmp_upload'
 if Path(sys.argv[1]).resolve()!=target:return
 src=(target/'tmp_upload.ino').read_text(encoding='utf-8-sig')
 if not re.search('AUTO2823-|DF_Rover_[0-9]{2}_|DF_EDUROVER2823_',src):return
 tag=(root/'last-build.txt').read_text().strip()
 if tag not in src or 'DF_Rover_01_' in src:raise ValueError('Integrasi EDUROVER tidak aktif.')
 b=Path(sys.argv[2]).read_bytes()
 import json
 options=Path(sys.argv[2]).parent/'build.options.json'
 profile=json.loads(options.read_text())['fqbn'] if options.exists() else ''
 verify(b,tag,profile)
 (root/'last-verified.txt').write_text(tag+' '+hashlib.sha256(b).hexdigest())
 print('EDUROVER OK',tag,len(b))
if __name__=='__main__':main()
