from pathlib import Path
import sys,os,hashlib,shutil,device
root=Path(os.environ['LOCALAPPDATA'])
dest=root/'EduRover/Auto2823'
board=root/'mind+/Arduino/packages/esp32/hardware/esp32s3/3.3.7-df'
cfg=board/'platform.local.txt'
here=Path(__file__).resolve().parent
source=here.parent.parent/'Arduino/EDUROVER_V28_23/secrets.h'
files=['device.py','runtime.txt','mapping.json','build.py','guard.py']
old={'runtime.txt': 'b18b239d6f791c08c32d251d37b93719f8e61e48ebebd074e0926d527601f902', 'build.py': '1d53aa47d7863e4f4d98eaaec969bfeb2cda273d8cb24edbd160a87c97731c7d'}
exe=Path(sys.executable).as_posix()
legacy=f'recipe.hooks.prebuild.8.pattern="{exe}" -I "{dest.as_posix()}/build.py" "{{build.source.path}}"'
rule=legacy+' "{build.flash_size}:{build.psram_type}:{build.partitions}:{build.f_cpu}:{build.boot}:{build.boot_freq}:{upload.erase_cmd}"\n'+f'recipe.hooks.objcopy.postobjcopy.9.pattern="{exe}" -I "{dest.as_posix()}/guard.py" "{{build.source.path}}" "{{build.path}}/{{build.project_name}}.bin"'
def active():
 return (dest/'secrets.h').is_file() and (dest/'secrets.h').read_bytes()==source.read_bytes() and (board/'platform.txt').is_file() and cfg.is_file() and cfg.read_text().strip()==rule and all((dest/f).is_file() and (dest/f).read_bytes()==(here/f).read_bytes() for f in files)
def install(remove=False):
 if cfg.exists() and cfg.read_text().strip() not in (legacy,rule):sys.exit('Konfigurasi lain ditemukan. Tidak diubah.')
 if remove:
  if cfg.exists():cfg.unlink()
  print('Integrasi nonaktif. Jangan upload proyek Rover.');return
 if not (board/'platform.txt').is_file() or sys.version_info<(3,12):sys.exit('Perlu ESP32-S3 3.3.7-df dan Python 3.12+')
 device.read(source)
 for f in files:
  src=(here/f).read_bytes()
  previous_hd={'runtime.txt': '924e741ee08a1edeb76416d48312080395765dcda8b2cab217f27e60a2658418', 'build.py': '34bc2dbfee3421cd7f1e587bf1acd483f45d75ecb3952cefb5b0fbdd722ecc69', 'guard.py': '376c60c2f8628b00b6862becbde1e5aed3088c7cb9265676198946eae9854301'}
  if f in previous_hd and (dest/f).exists() and hashlib.sha256((dest/f).read_bytes()).hexdigest()==previous_hd[f]:continue
  if f in ('build.py','guard.py') and (dest/f).exists() and hashlib.sha256((dest/f).read_bytes()).hexdigest()=={'build.py':'85d5d9865388a9b24a9c95149ca707dce127ce136b1e8919331dc13db084441b','guard.py':'f2fb950e91ee1998c22d00be63e9a41aca455f3b19d0d3445eb045ab507395d0'}[f]:continue
  if f=='build.py' and (dest/f).exists() and hashlib.sha256((dest/f).read_bytes()).hexdigest()=='8d9d8f70dbfb722505cd854efc9cb1c726d4ee2c7fc1626a4bf8761c54e5a74e':continue
  if f=='runtime.txt' and (dest/f).exists() and hashlib.sha256((dest/f).read_bytes()).hexdigest() in (
   '734076d3a391a5b55d00143c8b063227276699e22bcb2c53db24d1f34dec13b9',
   '88e8fad39cc22b7409f2d6acc2e783f2d9c4cc67abeb13d45cb697e109111ebe',
   'a47897f0d40144ba0be1fc6d95a416eae13ca858474ffde070948cead0c12b6a',
   'e9edc826ae123a353cea69260b01fd4d03d91b1b9af5f71e21501fa23dc42794',
   'f2505941a666a9aa953d3585414343795f513efa2d73bd7992039b4458cd6141',
   '99f0a14e3be29cdf1462bc5a73f5f27ba9b76eec0a7d9c7f98d0fe55b4cd2393',
   '89751736330b21c08ce773441b8aa3c20e1217c4aa600484f6b1f044e1836172',
   'da53161c9e5395c4503e66060ebe83103f1f978f44868d14fbbf7a6f9297ba57'
  ):continue
  if (dest/f).exists() and src!=(dest/f).read_bytes() and hashlib.sha256((dest/f).read_bytes()).hexdigest() not in (old.get(f),{'runtime.txt':'256f9dcda759cc0581055e2a14db2788093307f130db1383a01d87bf6af64380'}.get(f),{'runtime.txt': 'a9a10ca3c5d4770e7d8b3dd3dc902904b8513dc09c8c032b77275af212c05599', 'build.py': '8d9d8f70dbfb722505cd854efc9cb1c726d4ee2c7fc1626a4bf8761c54e5a74e', 'guard.py': 'f2fb950e91ee1998c22d00be63e9a41aca455f3b19d0d3445eb045ab507395d0'}.get(f),{'build.py': '18edab184d536ff79911592eb7478f1dc2bab275d85f4ad4863e932c67b38f90', 'guard.py': '153eca32ca6c28a324a495e00c172f866b1bf60a54505a3ce3802eac834da88a', 'runtime.txt': 'db6cc63ca2e56905df180f01f99234e765a3d4099c66c7a16ba3896f763bff38'}.get(f)):
   sys.exit('Ada perubahan lokal pada '+f+'. Tidak ditimpa.')
 dest.mkdir(parents=True,exist_ok=True)
 for f in files:
  if not (dest/f).exists() or (dest/f).read_bytes()!=(here/f).read_bytes():
   tmp=dest/(f+'.tmp');shutil.copyfile(here/f,tmp);tmp.replace(dest/f)
 tmp=dest/'secrets.tmp';shutil.copyfile(source,tmp);tmp.replace(dest/'secrets.h')
 if not active():
  tmp=cfg.with_suffix('.tmp2823');tmp.write_text(rule+'\n');tmp.replace(cfg)
 if not active():sys.exit('Pemasangan tidak lengkap')
 print('Integrasi EDUROVER aktif. Buka ulang Mind+ jika konfigurasi belum terbaca.')
if __name__=='__main__':
 if sys.argv[1:]==['--install']:install()
 elif sys.argv[1:]==['--remove']:install(True)
 else:print('Aktif' if active() else 'Tidak aktif. Gunakan --install.')
