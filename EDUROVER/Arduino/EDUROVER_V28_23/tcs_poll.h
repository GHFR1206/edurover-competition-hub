#pragma once

#include <stdint.h>
#include "config.h"


namespace edu {
struct ColorSample {
  uint32_t us;
  uint16_t clear, red, green, blue;
};

// Hanya dipanggil tugas pemilik bus. Satu transaksi gabungan per percobaan.
template<class Bus>
bool colorPoll(Bus &bus, uint32_t now, uint32_t &lastPoll, ColorSample &sample) {
  static_assert(EDU_TCS_POLL_US >= 25000 && EDU_TCS_READ_BYTES == 9, "TCS timing/frame");
  if (uint32_t(now - lastPoll) < EDU_TCS_POLL_US) return false;
  lastPoll = now;
  uint8_t data[EDU_TCS_READ_BYTES];
  for (int attempt = 0; attempt < 2; ++attempt) {
    bus.beginTransmission(uint8_t(EDU_TCS_ADDR));
    bus.write(uint8_t(EDU_TCS_CMD_REG));
    if (bus.endTransmission(false) != 0 ||
        bus.requestFrom(uint8_t(EDU_TCS_ADDR), sizeof(data)) != sizeof(data)) {
      while (bus.available()) bus.read();
      continue;
    }
    int count = 0;
    while (count < EDU_TCS_READ_BYTES && bus.available()) {
      int value = bus.read();
      if (value < 0) break;
      data[count++] = uint8_t(value);
    }
    if (count != EDU_TCS_READ_BYTES) continue;
    if (!(data[0] & 1)) return false;
    auto channel = [&](int i) -> uint16_t {
      return uint16_t(data[i]) | (uint16_t(data[i+1]) << 8);
    };
    sample = {now, channel(1), channel(3), channel(5), channel(7)};
    return true;
  }
  return false;
}
} // namespace edu

