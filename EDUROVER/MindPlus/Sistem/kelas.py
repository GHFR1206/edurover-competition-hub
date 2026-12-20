"""Local teacher checks. No network, no automatic upload."""
import os,json,re,zipfile,hashlib,webbrowser
from pathlib import Path
import sys
sys.path.insert(0,str(Path(__file__).resolve().parent))
import setup,build,guard
root=Path(__file__).resolve().parent
cache=setup.root/'mind+/cache/tmp_upload'
project=root.parent/'EDUROVER-Auto-28.23.mpcode'
def need(ok,msg):
 if not ok:raise ValueError(msg)
def doc(path):
 with zipfile.ZipFile(path) as z:
  need(z.getinfo('project.json').file_size<=2000000,'Proyek terlalu besar')
  return json.loads(z.read('project.json'))
def inspect(path, compile_source=False):
 d=doc(path)
 need(not d['code'] and len(d['targets'])==1 and d['extensions']==['dev-DFRobot-Esp32S3@0.0.3'],'Gunakan Auto ESP32-S3.')
 t=d['targets'][0];b=t['blocks']
 starts=[k for k,x in b.items() if x['opcode']=='dev-DFRobot-Esp32S3@0.0.3_start']
 need(len(starts)==1 and len(b)==115,'Perlu satu program standar, 27 tahap dan 29 simpang.')
 last=None;k=starts[0]
 def take(op):
  nonlocal k,last
  x=b.get(k)
  need(x and x['parent']==last and x['opcode']==op,'Susunan berubah setelah '+str(last))
  last,k=k,x['next']
  return x
 take(b[k]['opcode'])
 def number(x):
  need(x[0]==1 and isinstance(x[1],list) and x[1][0]==4,'Gunakan angka langsung.')
  return str(x[1][1])
 parts=[];mapping=json.loads((root/'mapping.json').read_text())
 for i in range(1,28):
  if i==13:
   f=take('control_forever')
   need(k is None,'Forever harus terakhir.')
   k=f['inputs']['SUBSTACK'][1]
  x=take('procedures_call');name=x['mutation']['proccode']
  fn='DF_'+name.split(' %')[0].replace(' ','_')
  need(fn in mapping and name.startswith(f'Rover {i:02} '),f'Cek blok {i:02}')
  defs=[v for v in b.values() if v['opcode']=='procedures_definition' and b[v['inputs']['custom_block'][1]]['mutation']['proccode']==name]
  need(len(defs)==1 and defs[0]['next'] is None,'Definisi tidak boleh berubah.')
  a=[]
  if i==1:
   a=[number(x['inputs'][n]) for n in json.loads(x['mutation']['argumentids'])]
  if 6<=i<=11:
   for j in range([5,5,3,7,5,4][i-6]):
    r=take('data_setvariableto');v,vid=r['fields']['VARIABLE']
    need(t['variables'][vid][0]==v and v in ('Kanan','Kiri','Lurus'),f'Periksa arah {i}.{j+1}')
    a.append('"'+v+' '+number(r['inputs']['VALUE'])+'"')
  if i==13:parts.append('}\nvoid loop() {')
  parts.append(fn+'('+', '.join(a)+');')
 need(not k,'Ada blok tambahan.')
 # Validate values via the same translator used at Compile; no user code executed.
 source='void setup() {\n'+'\n'.join(parts)+'\n}\n'
 # Convert encoded route arguments without interpreting them as marker calls.
 result=build.convert(source)
 if compile_source:return result
 body=result[2]
 return re.findall('if .*return;',body)
def verified(path):
 need(setup.active(),'Pasang integrasi dahulu.')
 expected=inspect(path)
 d=setup.dest
 tag,full,body=build.convert((d/'last-generated.txt').read_text(encoding='utf8'))
 extra=body.split('void setup() {',1)[1]
 need(not [l for l in extra.splitlines() if l.strip() and l.strip() not in ('}', 'void loop() {') and not l.strip().startswith(('//','if (!arena::'))], 'Ada kode tambahan di luar susunan kelas.')
 need(expected==re.findall('if .*return;',body),'Profil atau rute berbeda. Compile proyek yang dipilih.')
 need(full==(cache/'tmp_upload.ino').read_text(encoding='utf-8-sig'),'Kode terakhir berbeda. Compile ulang.')
 file=max(cache.glob('fast_build_*/tmp_upload.ino.bin'),key=lambda f:f.stat().st_mtime_ns)
 profile=json.loads((file.parent/'build.options.json').read_text())['fqbn']
 need(profile in [(root/name).read_text().strip() for name in ('MindPlus-fqbn.txt','MindPlus-16MB-fqbn.txt')],'Profil board belum sesuai N16R8.')
 need(file.stat().st_mtime_ns>=(d/'last-build.txt').stat().st_mtime_ns,'Compile belum selesai.')
 data=file.read_bytes();guard.verify(data,tag,profile)
 need((d/'last-verified.txt').read_text().strip()==tag+' '+hashlib.sha256(data).hexdigest(),'Belum lolos pengaman sesudah Compile.')
 return tag,data
def gui():
    from ruang import launch
    launch('kelas')

if __name__=='__main__':
    gui()
