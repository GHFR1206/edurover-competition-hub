
from pathlib import Path
import re
keys='EDU_WIFI_SSID EDU_WIFI_PASS EDU_AP_SSID EDU_AP_PASS EDU_OTA_PASS EDU_WEB_USER EDU_HOSTNAME EDU_ROBOT_ID EDU_REPORT_URL EDU_REPORT_API_KEY'.split()
def read(path):
 data=path.read_text(encoding='utf-8-sig')
 out={}
 for k in keys:
  values=re.findall(r'(?m)^#define[ \t]+'+k+r'[ \t]+"([^"\\\r\n]*)"[ \t]*(?://.*)?$',data)
  if len(values)!=1:raise ValueError('Periksa tanda kutip di secrets.h untuk '+k)
  out[k]=values[0]
 for k in keys[:2]+[keys[2]]:
  if k!='EDU_WIFI_PASS' and not 1<=len(out[k].encode())<=32:raise ValueError('SSID perlu 1–32 byte.')
 for k in ['EDU_AP_PASS','EDU_WIFI_PASS','EDU_OTA_PASS']:
  if not 8<=len(out[k].encode())<=63:raise ValueError(k+' perlu 8–63 byte.')
 for k in ['EDU_ROBOT_ID','EDU_WEB_USER','EDU_HOSTNAME']:
  if not re.fullmatch('[A-Za-z0-9][A-Za-z0-9-]{0,30}',out[k]):raise ValueError('Periksa '+k)
 if bool(out[keys[-1]])!=bool(out[keys[-2]]):raise ValueError('Lengkapi kedua isian REPORT atau kosongkan keduanya.')
 return out
def fill(base,path):
 values=read(path)
 return re.sub(r'@(EDU_[A-Z_]+)@',lambda m:values[m[1]],base)
