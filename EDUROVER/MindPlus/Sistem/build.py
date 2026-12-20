from pathlib import Path
import sys,os,re,json,hashlib
root=Path(__file__).resolve().parent
sys.path.insert(0,str(root))
import device
def require(x,msg):
 if not x:raise ValueError('EDUROVER 28.23: '+msg)
def menus(data):
 # Only the six empty route calls mark a group of direction assignments.
 header=r'(?m)^([ \t]*DF_Rover_(0[6-9]|10|11)_\w+)\(\);[ \t]*$'
 if not re.search(header,data):return data
 lines=data.split('\n')
 out=[]
 skip=0
 for i,line in enumerate(lines):
  if i<skip:continue
  start=re.fullmatch(header,line)
  if not start:
   out.append(line)
   continue
  n=int(start[2])
  values=[]
  for k in range(1,[5,5,3,7,5,4][n-6]+1):
   row=lines[i+k] if i+k<len(lines) else ''
   m=re.fullmatch(r'\s*mind_n_(Kanan|Kiri|Lurus)\s*=\s*(\d{1,3}(?:\.\d{1,2})?);[ \t]*',row)
   require(m and float(m[2])<=300,f'Rute {n:02}, baris {k}. Pilih Kanan, Kiri atau Lurus dan isi 0-300 cm (maksimal 2 desimal).')
   values.append(f'"{m[1]} {m[2]}"')
  skip=i+len(values)+1
  out.append(start[1]+'('+', '.join(values)+');')
 data='\n'.join(out)
 def decl(m):
  rest=[v.strip() for v in m[2].split(',') if v.strip() not in ('mind_n_Kanan','mind_n_Kiri','mind_n_Lurus')]
  if not rest:return ''
  return m[1]+'volatile float '+', '.join(rest)+';\n\n\n'
 data=re.sub(r'(?m)^(// [^\n]*\n)volatile float ([\w, ]+);\n\n\n',decl,data,count=1)
 require(not re.search(r'\bmind_n_(Kanan|Kiri|Lurus)\b',data),'Cek jumlah baris tiap rute. Variabel arah hanya untuk rute 06-11.')
 return data
def convert(data):
 data=menus(data)
 names=json.loads((root/'mapping.json').read_text())
 stages=[]
 path=[]
 def stage(m):
  name,args=m.groups()
  require(name in names,'nama blok berubah. Gunakan nama asli di My Blocks')
  n=int(name.split('_')[2])
  stages.append(n)
  if n==1:
   v=[s.strip() for s in args.split(',')]
   require(len(v)==3 and v[0].isdigit(),'blok 01 perlu PWM bulat, cm, persen')
   for s,lo,hi,field in zip(v,[60,.5,30],[230,14,100],['PWM','maju (cm)','skala (%)']):
    require(re.fullmatch(r'\d{1,3}(\.\d{1,3})?',s) and lo<=float(s)<=hi,f'Blok 01, {field}. Masukkan {lo} sampai {hi}.')
   args=', '.join(str(int(s)) if s.isdigit() else str(float(s)) for s in v)
  elif 6<=n<=11:
   if name.startswith('DF_Rover_'):
    tokens=[]
    for i,field in enumerate(args.split(','),1):
     match=re.fullmatch(r'"(kanan|kiri|lurus) +(\d{1,3}(?:\.\d{1,2})?)"',field.strip(),re.I)
     require(match and float(match[2])<=300,
             f'Blok {n:02}, kotak {i}. Tulis Kanan, Kiri atau Lurus lalu jarak 0 sampai 300 cm. Contoh Kanan 15.2')
     tokens.append({'kanan':'R','kiri':'L','lurus':'S'}[match[1].lower()]+match[2])
   else:
    require(re.fullmatch(r'"[a-zA-Z0-9 .]+"',args),'rute harus teks R/L/S')
    tokens=args[1:-1].upper().split()
   require(len(tokens)==[5,5,3,7,5,4][n-6],f'jumlah langkah blok {n} salah')
   points=[]
   for t in tokens:
    require(re.fullmatch(r'[RLS]\d{1,3}(\.\d{1,2})?',t) and float(t[1:])<=300,'arah/jarak tidak valid')
    path.append(dict(R='Kanan',L='Kiri',S='Lurus')[t[0]]+' · '+(t[1:]+' cm' if float(t[1:]) else 'jarak belum diketahui'))
    points.append('{%d, %.2ff}'%({'R':1,'L':-1,'S':0}[t[0]],float(t[1:])))
   args=', '.join(points)
  else:require(not args,'parameter tidak dikenal')
  return '  if (!arena::'+names[name]+'('+args+')) return;'
 # Preserve ordinary generated C++ and replace only reserved, empty procedures.
 reserved=r'DF_(?:EDUROVER2823_|Rover_\d\d_)\w+'
 body=re.sub(r'(?m)^void '+reserved+r'\([^()\n]*\)\s*(?:;|\{\s*\})[ \t]*\n?','',data)
 body=re.sub(r'(?m)^[ \t]*('+reserved+r')\((.*)\);[ \t]*$',stage,body)
 require(not re.search(reserved,body),'definisi blok khusus tidak boleh diisi atau diganti')
 require(stages==list(range(1,28)),'gunakan blok 01-27 sekali dan berurutan')
 # Preserve the original OTA source spelling across Mind+ EN and ZH.
 # Match only generated headings, never edit block values or user strings.
 body=body.replace('\n// Main program start\nvoid setup() {',
                   '\n// 主程序开始\nvoid setup() {',1)
 if body.endswith('\n// Custom function\n'):
  body=body.removesuffix('// Custom function\n')+'// 自定义函数\n'
 start=body.index('void setup() {')
 loop=body.index('void loop() {')
 for section,count in [(body[start:loop],12),(body[loop:],15)]:
  require(section.count('if (!arena::')==count,'periksa posisi Forever')
  depth=0
  for line in section.splitlines():
   if 'if (!arena::' in line:require(depth==1,'blok wajib di tingkat utama')
   depth+=line.count('{')-line.count('}')
 base=(root/'runtime.txt').read_text(encoding='utf8')
 cfg=root/'secrets.h' if (root/'secrets.h').exists() else root.parent.parent/'Arduino/EDUROVER_V28_23/secrets.h'
 base=device.fill(base,cfg)
 require(len(path)==29 and base.count('/*EDU_ROUTE*/')==1,'Rute atau runtime tidak lengkap')
 base=base.replace('/*EDU_ROUTE*/',json.dumps(path,ensure_ascii=False)[1:-1])
 import zlib
 i=base.index('static const char EDU_PAGE[] PROGMEM = ')
 j=base.index(')web";',i)+6
 page=base[i:j].split('R"web(',1)[1].rsplit(')web";',1)[0].replace(')web" EDU_FW_VERSION R"web(','V28.23')
 require('R"web(' not in page and 'id="lessonRoute"' in page,'Dashboard tidak lengkap')
 # Pisahkan data font dan teks dalam dua blok pada satu aliran gzip.
 raw=page.encode()
 end=raw.rindex(b'}',0,raw.index(b'*{box-sizing'))+1
 codec=zlib.compressobj(9,wbits=31)
 blob=codec.compress(raw[:end])+codec.flush(zlib.Z_BLOCK)+codec.compress(raw[end:])+codec.flush()
 data='static const unsigned char EDU_PAGE[] PROGMEM = {\n'+',\n'.join(','.join(map(str,blob[n:n+32])) for n in range(0,len(blob),32))+'\n};'
 base=base[:i]+data+base[j:]
 prefix,tail=base.split('void setup() {',1)
 tail=tail[tail.index('#define EDU_FILE_Arena2823_h'):]
 tag='AUTO2823-'+hashlib.sha256((body+base).encode()).hexdigest()[:12]
 tail=tail.replace('jInt(s, "slot_bytes", ESP.getFreeSketchSpace());','jInt(s, "slot_bytes", ESP.getFreeSketchSpace());\n  jStr(s, "mind_build", "'+tag+'");',1)
 return tag,prefix+body+'\n'+tail,body
def main():
 src=Path(sys.argv[1]).resolve()
 target=Path(os.environ['LOCALAPPDATA'])/'mind+/cache/tmp_upload'
 if src!=target or target.is_symlink() or target.is_junction():return
 p=src/'tmp_upload.ino'
 if not p.is_file() or p.is_symlink() or p.stat().st_nlink!=1:return
 data=p.read_text(encoding='utf-8-sig')
 if 'DF_EDUROVER2823_' not in data and not re.search(r'DF_Rover_\d\d_',data):return
 if len(sys.argv)>2:
  require(sys.argv[2]=='16MB:opi:app3M_fat9M_16MB:240000000L:qio:80m:','Periksa N16R8, partisi 16M Flash (3MB APP/9.9MB FATFS) sesuai robot, CPU 240, QIO 80, Erase Disabled. Diterima '+sys.argv[2])
 tag,code,body=convert(data)
 (root/'last-generated.txt').write_text(data,encoding='utf8')
 (root/'last-stages.txt').write_text(body,encoding='utf8')
 (root/'last-build.txt').write_text(tag)
 p.write_text(code,encoding='utf8',newline='\n')
 print('EDUROVER',tag,'27 blocks validated')
if __name__=='__main__':main()
