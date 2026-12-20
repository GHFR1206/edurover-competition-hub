"""Compile the actual Arduino/Mind+ motion classifier with simulated wheel samples."""
from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parents[2] / 'EDUROVER'
arduino = (root / 'Arduino/EDUROVER_V28_23/Arena.h').read_text()
runtime = (root / 'MindPlus/Sistem/runtime.txt').read_text()
motion = arduino[arduino.index('struct RedMotion {'):arduino.index('static RedMotion redMotion;')]
assert motion in runtime
source = """
#include <cassert>
#include <cmath>
#include <cstdint>
enum { EVT_RED_AVOIDED, EVT_RED_VIOLATION, EVT_RED_REVIEW };
constexpr float RED_BACK_MIN_CM = 4.5f;
""" + motion + """
int main() {
    RedMotion a{};
    assert(a.sample(0,0,0,0,false,false,false,false,100)==-1);
    assert(a.sample(5,5,-70,-70,true,true,false,false,500)==-1);
    assert(a.sample(9,9,-60,60,true,false,true,false,900)==EVT_RED_AVOIDED);
    RedMotion b{};
    assert(b.sample(3,3,80,80,false,false,false,false,100)==-1);
    assert(b.sample(4,4,80,80,true,false,false,false,200)==EVT_RED_VIOLATION);
    RedMotion c{};
    assert(c.sample(4,4,0,0,true,false,false,false,200)==-1);
    assert(c.sample(6,6,-60,60,true,false,true,false,900)==-1);
    assert(c.sample(6,6,0,0,true,false,false,false,10001)==EVT_RED_REVIEW);
    assert(c.sample(6,6,0,0,true,false,false,true,1000)==EVT_RED_REVIEW);
}
"""
with tempfile.TemporaryDirectory() as tmp:
    exe = Path(tmp) / 'red_motion'
    subprocess.run(['g++', '-std=c++17', '-x', 'c++', '-', '-o', exe],
                   text=True, input=source, check=True)
    subprocess.run([exe], check=True)
print('Arduino and Mind+ red motion checks passed')
