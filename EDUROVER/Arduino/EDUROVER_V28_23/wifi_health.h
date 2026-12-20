#pragma once

#include <stdint.h>

namespace edu {
// Hanya task jaringan yang menulis state ini. Semua waktu relatif dan tahan rollover.
struct WifiHealth {
  enum Action { NONE, REJOIN, REBIND };
  uint32_t ip=0, epoch=0, lastTry=0, lastTraffic=0, retries=0, restores=0;
  unsigned misses=0;
  bool proven=false, pending=false;

  void traffic(uint32_t now) { lastTraffic=now; misses=0; }

  Action poll(uint32_t now, uint32_t address, uint32_t generation,
              int probe, bool busy) {
    if (ip != address || epoch != generation) {
      ip=address;
      epoch=generation;
      pending=ip!=0;
      proven=false;
      lastTry=now;
      traffic(now);
    }
    if (busy) {
      traffic(now);
      lastTry=now;
      return NONE;
    }
    if (pending) {
      pending=false;
      ++restores;
      return REBIND;
    }
    if (ip) {
      // Hotspot yang tidak pernah membalas ICMP tidak memicu putus paksa.
      if (probe>0) { proven=true; misses=0; }
      else if (probe<0 && proven && misses<5) ++misses;
      if (misses<5 || now-lastTraffic<20000 || now-lastTry<30000) return NONE;
    } else if (now-lastTry<10000) return NONE;
    lastTry=now;
    misses=0;
    ++retries;
    return REJOIN;
  }
};
}

