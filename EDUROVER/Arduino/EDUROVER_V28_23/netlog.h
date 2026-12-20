#pragma once
// =====================================================================
// NETLOG
// Print yang menulis ke dua tujuan sekaligus: USB serial dan ring buffer
// di RAM yang dibaca endpoint /log.
// =====================================================================

#include <Arduino.h>
#include "config.h"


/**
 * Sink log ganda: mirror ke USB dan simpan ke ring buffer untuk web.
 *
 * Tulis dari task mana pun aman karena indeks buffer dilindungi critical
 * section. Pembacaan memakai kursor lokal pemanggil (bukan menggeser
 * posisi baca global), jadi beberapa klien /log tidak saling mengganggu.
 */
class NetLog : public Print {
public:
  enum { SZ = EDU_NETLOG_SZ };

  /** Buka USB serial dan matikan timeout tulis agar tidak memblokir. */
  // [SERIAL-01] Mulai serial USB.
  void begin(unsigned long baud) {
    Serial.begin(baud);
#if EDU_NET_USB_NOBLOCK && defined(ARDUINO_USB_CDC_ON_BOOT) && ARDUINO_USB_CDC_ON_BOOT
    Serial.setTxTimeoutMs(0);
#endif
  }

  // [SERIAL-02] Periksa jumlah byte yang menunggu dibaca.
  int available() { return Serial.available(); }
  // [SERIAL-03] Ambil satu karakter perintah.
  int read() { return Serial.read(); }

  // [SERIAL-04] Teruskan satu byte ke buffer.
  size_t write(uint8_t c) override { return write(&c, 1); }

  // [SERIAL-05] Salin keluaran serial ke riwayat web.
  size_t write(const uint8_t* b, size_t n) override {
#if EDU_NET_MIRROR_USB
    Serial.write(b, n);
#endif
    portENTER_CRITICAL(&_mux);
    for (size_t i = 0; i < n; i++) {
      _buf[_wr % SZ] = b[i];
      _wr = _wr + 1;
    }
    portEXIT_CRITICAL(&_mux);
    return n;
  }

  /**
   * Ambil byte dari ring buffer mulai kursor rd.
   *
   * @param rd    kursor baca milik pemanggil; dimajukan sepanjang data terkirim
   * @param out   buffer tujuan
   * @param maxn  kapasitas buffer tujuan (byte)
   * @return      jumlah byte yang ditulis ke out
   * @note  Bila pembaca tertinggal lebih dari SZ byte, kursor dimajukan ke
   *        data tertua yang masih tersimpan.
   */
  // [SERIAL-06] Baca log sejak posisi terakhir.
  size_t readFrom(uint32_t& rd, uint8_t* out, size_t maxn) {
    size_t n = 0;
    portENTER_CRITICAL(&_mux);
    if ((uint32_t)(_wr - rd) > (uint32_t)SZ) rd = _wr - SZ;
    while (rd != _wr && n < maxn) out[n++] = _buf[(rd++) % SZ];
    portEXIT_CRITICAL(&_mux);
    return n;
  }

private:
  uint8_t _buf[SZ];
  volatile uint32_t _wr = 0;
  portMUX_TYPE _mux = portMUX_INITIALIZER_UNLOCKED;
};

// Objek tunggal dipakai seluruh firmware. Karena semua modul berada dalam
// satu unit kompilasi (.ino + header), definisi di header ini aman.
NetLog NetSerial;

// Peringatan: makro ini mengganti seluruh pemakaian `Serial.` setelah baris
// ini menjadi NetSerial, sehingga setiap log ikut tampil di endpoint /log.
// Ini disengaja (mirror log ke web dan USB). Jangan hapus atau pindahkan
// sebelum definisi NetLog di atas, dan jangan memakai `Serial0`/`Serial.`
// mentah di modul lain tanpa memahami efeknya.
#define Serial NetSerial

