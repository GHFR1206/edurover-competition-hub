#pragma once

extern EduRoverV4 edurover;
// [WARNA-01] Indeks 0..6 tetap sesuai tombol V25. Gelap = sensor ditutup.
const char *COLOR_NAME[] = {"putih", "ungu",  "pink",  "merah",    "biru",     "kuning",
                            "hijau", "hitam", "gelap", "transisi", "IR putih", "IR hitam"};
struct Raw {
  uint16_t v[4];
};
constexpr int NS = 40;
struct Calibration {
  Raw rows[9][NS];
  uint8_t ir[2]; // level port setelah diurutkan menurut S1..S7
  uint16_t mask;
} cal;
struct ColorDiag {
  bool valid, dimBlack, greenRejected, rgbRejected, holding;
  int nearest;
  float d[9], lim, spread;
} g_cd;
float KAL[9][4], center[8][4], g_colLim[9];
ColorId g_colCur = COL_NONE, candidateColor = COL_NONE;
uint32_t lastColorMs = 0, g_colRagu = 0;
int consecutive = 0;
bool colorOK = false, irOK = false;
float g_exitLim[9], g_p95[9];
ColorId voteWindow[5];
uint8_t voteIndex = 0, neutralVotes = 0;
// [WARNA-18] Hanya putih dan hitam memakai jalur suara navigasi.
bool navColor(ColorId k) {
  return k == COL_BLACK || k == COL_WHITE;
}
// [WARNA-19] Jangan membawa suara lama melewati penanda, reset atau data basi.
void clearVotes() {
  for (auto &v : voteWindow) v = COL_NONE;
  voteIndex = neutralVotes = 0;
}
constexpr float margin2 = .00025f;         // batas selisih kroma kuadrat (aman untuk ungu gelap vs hitam)
constexpr float HEIGHT_MIN_SCALE = .32f;   // batas bawah skala kecerahan (gelombang spanduk 8->12.5 mm ~0.41x)
constexpr float HEIGHT_MAX_SCALE = 2.85f;  // batas atas skala kecerahan (gelombang spanduk 12.5->8 mm ~2.44x + silau)
// [WARNA-25] Urutkan 40 nilai hanya saat inisialisasi dan kalibrasi.
void sort40(float *a) {
  for (int i = 1; i < NS; i++) {
    float v = a[i];
    int j = i;
    while (j && a[j - 1] > v) {
      a[j] = a[j - 1];
      j--;
    }
    a[j] = v;
  }
}
// [WARNA-02] Median 40 sampel mengurangi efek satu pembacaan ekstrem.
float median40(float *a) {
  sort40(a);
  return (a[19] + a[20]) * .5f;
}
// [WARNA-03] Kurangi gelap, seimbangkan kanal terhadap putih, lalu normalisasi
// terhadap jumlah R_wb+G_wb+B_wb (BUKAN dibagi C) agar perubahan rasio (R+G+B)/C
// pada spanduk bergelombang / tepi garis 8-12.5 mm tidak meledakkan d².
bool features(const Raw &s, float *x) {
  float w[4], a[4], wb[3], sum = 0;
  for (int i = 0; i < 4; i++) {
    w[i] = KAL[0][i] - KAL[8][i];
    a[i] = fmaxf(0, s.v[i] - KAL[8][i]);
    if (w[i] <= 0 || s.v[i] >= 10240)
      return false;
  }
  x[3] = a[3] / w[3];
  for (int i = 0; i < 3; i++) {
    wb[i] = a[i] / w[i];
    sum += wb[i];
  }
  for (int i = 0; i < 3; i++)
    x[i] = (a[3] < 4 || sum < 1e-6f) ? 0 : (wb[i] / sum);
  return true;
}
// [WARNA-04] Jarak kuadrat 3D kromatik (invarian terhadap tinggi sensor 8-12.5 mm) & 4D untuk diagnostik.
float chromaDistance2(const float *a, const float *b) {
  float sum = 0;
  for (int i = 0; i < 3; ++i) {
    float d = a[i] - b[i];
    sum += d * d;
  }
  return sum;
}
float distance2(const float *a, const float *b) {
  float d = 0;
  for (int i = 0; i < 4; i++) {
    float v = a[i] - b[i];
    d += v * v;
  }
  return d;
}
// [WARNA-05] Hapus riwayat konfirmasi agar warna lama tidak ikut misi baru.
void resetColorVotes() {
  clearVotes();
  consecutive = 0;
  candidateColor = g_colCur = COL_NONE;
}
void colorReset() {
  resetColorVotes();
  lastColorMs = 0;
  g_cd = ColorDiag{};
}
// [WARNA-06] Bangun pusat median dan batas tiap kelas dari sampel tersimpan.
void colorInit() {
  colorReset();
  colorOK = false;
  for (int k=0; k<9; ++k) g_p95[k] = g_colLim[k] = g_exitLim[k] = 0;
  irOK = (cal.mask & 1536) == 1536 && (cal.ir[0] ^ cal.ir[1]) == 127;
  float tmp[NS], x[NS][4];
  for (int k = 0; k < 9; k++)
    for (int j = 0; j < 4; j++) {
      for (int i = 0; i < NS; i++)
        tmp[i] = cal.rows[k][i].v[j];
      KAL[k][j] = median40(tmp);
    }
  if ((cal.mask & 511) != 511)
    return;
  for (int k = 0; k < 8; k++) {
    for (int i = 0; i < NS; i++)
      if (!features(cal.rows[k][i], x[i]))
        return;
    for (int j = 0; j < 4; j++) {
      for (int i = 0; i < NS; i++)
        tmp[i] = x[i][j];
      center[k][j] = median40(tmp);
    }
    // [WARNA-20] P95 metode nearest-rank adalah nilai ke-38 dari 40 d² kroma 3D terurut
    // agar variasi jarak 8-12.5 mm tidak mempersempit/merusak ambang kelas.
    for (int i=0; i<NS; ++i) tmp[i] = chromaDistance2(x[i], center[k]);
    sort40(tmp);
    g_p95[k] = tmp[37];
  }
  for (int k = 0; k < 8; k++) {
    float near = 100;
    for (int j = 0; j < 8; j++) {
      if (j == k) continue;
      // Putih dan hitam dipisahkan oleh kecerahan geometrik (bMid), bukan kroma 3D.
      if (navColor(ColorId(k)) && navColor(ColorId(j))) continue;
      near = fminf(near, chromaDistance2(center[k], center[j]));
    }
    if (near <= margin2)
      return;
    // [WARNA-21] Limiter diperlebar agar pembacaan tidak mudah terkunci di transisi
    // saat spanduk bergelombang (8..12.5 mm), tetap menjaga separasi antarkelas.
    float baseline = navColor(ColorId(k)) ? .30f : .28f;
    g_colLim[k] = fminf(.36f * near, baseline * near + 3.0f * g_p95[k]);
    g_exitLim[k] = fminf(.44f * near, 1.35f * g_colLim[k]);
  }
  if (center[7][3] >= 1)
    return;
  colorOK = true;
}
// [WARNA-07] Pisahkan skema V26 dari data NVS lama yang tidak memiliki hitam.
void colorLoadCal() {
  Preferences p;
  if (p.begin("rover26", true)) {
    if (p.getBytesLength("samples") == sizeof cal)
      p.getBytes("samples", &cal, sizeof cal);
    p.end();
  }
}
// [WARNA-08] Simpan satu blok lengkap. Kegagalan tulis dilaporkan ke operator.
bool saveSamples() {
  Preferences p;
  if (!p.begin("rover26", false))
    return false;
  bool ok = p.putBytes("samples", &cal, sizeof cal) == sizeof cal;
  p.end();
  return ok;
}
// [WARNA-17] Pisahkan penanda berwarna dari tepi netral hitam dan putih.
// Bandingkan RGB terkoreksi tanpa komponen keempat agar C tidak menentukan sendiri.
bool markerMatchesRGB(const float *x, int k) {
  float neutral = fminf(chromaDistance2(x, center[COL_WHITE]),
                        chromaDistance2(x, center[COL_BLACK]));
  return chromaDistance2(x, center[k]) < neutral;
}
// [WARNA-09] Klasifikasi invarian jarak (8-12.5 mm):
//   * 6 penanda berwarna memakai kroma 3D (invarian jarak) + gerbang kecerahan lebar [0.32x..2.85x].
//   * Putih vs hitam memakai kroma netral + titik tengah kecerahan geometrik sqrt(hitam * putih)
//     dengan histeresis, sehingga gelombang spanduk tidak mengunci pembacaan di TRANSISI.
ColorId classify(const Raw &s) {
  float x[4];
  g_cd = ColorDiag{};
  if (!colorOK || !features(s, x))
    return COL_NONE;
  if (s.v[3] < KAL[8][3] + 4)
    return center[7][3] * (KAL[0][3] - KAL[8][3]) < 4 ? COL_BLACK : COL_NONE;

  for (int k = 0; k < 8; ++k) g_cd.d[k] = chromaDistance2(x, center[k]);

  int marker = COL_PURPLE;
  for (int k = COL_PURPLE + 1; k <= COL_GREEN; ++k)
    if (g_cd.d[k] < g_cd.d[marker]) marker = k;
  float dMarker = g_cd.d[marker];
  float secondMarker = 1e9f;
  for (int k = COL_PURPLE; k <= COL_GREEN; ++k)
    if (k != marker) secondMarker = fminf(secondMarker, g_cd.d[k]);

  float dNeutral = fminf(g_cd.d[COL_WHITE], g_cd.d[COL_BLACK]);
  float bMid = sqrtf(fmaxf(1e-6f, center[COL_BLACK][3] * center[COL_WHITE][3]));
  g_cd.valid = true;

  // Jalur 1: kroma 3D lebih dekat ke salah satu penanda berwarna daripada ke netral.
  if (dMarker < dNeutral) {
    g_cd.nearest = marker;
    g_cd.holding = g_colCur == ColorId(marker);
    g_cd.lim = g_cd.holding ? g_exitLim[marker] : g_colLim[marker];
    // Penanda gelap (mis. ungu) yang kroma 3D-nya dekat dengan hitam tidak boleh tercekik
    // di ambang mikro (<0.0026) ketika kecerahan sampel benar-benar berada pada pita penanda.
    if (g_colLim[marker] > 0.0f && x[3] >= 0.68f * center[marker][3] &&
        x[3] <= 1.65f * center[marker][3])
      g_cd.lim = fmaxf(g_cd.lim, g_cd.holding ? 0.0036f : 0.0026f);
    g_cd.spread = fminf(secondMarker, dNeutral) - dMarker;
    bool brightOk = (x[3] >= HEIGHT_MIN_SCALE * center[marker][3]) &&
                    (x[3] <= HEIGHT_MAX_SCALE * center[marker][3]);
    if (!brightOk || dMarker >= g_cd.lim || g_cd.spread < margin2) {
      g_colRagu++;
      return COL_NONE;
    }
    return ColorId(marker);
  }

  // Jalur 2: kroma netral (putih / hitam / tepi abu-abu).
  // dNeutral <= dMarker sudah menjamin sampel lebih dekat ke netral daripada ke penanda mana pun
  // (termasuk ungu gelap), jadi batas netral memakai lantai minimal agar tidak tercekik ungu.
  ColorId bestNeutral = (x[3] >= bMid) ? COL_WHITE : COL_BLACK;
  g_cd.nearest = bestNeutral;
  g_cd.holding = g_colCur == bestNeutral;
  g_cd.lim = g_cd.holding ? g_exitLim[bestNeutral] : g_colLim[bestNeutral];
  g_cd.spread = dMarker - dNeutral;

  float nLim = fmaxf(g_cd.lim, g_cd.holding ? 0.0055f : 0.0040f);
  g_cd.lim = nLim;
  if (dNeutral >= nLim) {
    g_colRagu++;
    return COL_NONE;
  }

  float wMin = (g_colCur == COL_WHITE) ? (1.02f * bMid) : (1.15f * bMid);
  float bMax = (g_colCur == COL_BLACK) ? (1.05f * bMid) : (0.92f * bMid);
  float bMin = ((g_colCur == COL_BLACK) ? 0.28f : HEIGHT_MIN_SCALE) * center[COL_BLACK][3];

  // Putih: tidak ada batas atas x[3] (selama sensor < saturasi 10240) agar gelombang 8 mm tetap putih.
  if (x[3] >= wMin)
    return COL_WHITE;

  // Hitam: rentang lebar mencakup 12.5 mm redup hingga 8.0 mm terang/silau.
  if (x[3] >= bMin && x[3] <= bMax) {
    if (x[3] < 0.85f * center[COL_BLACK][3] || x[3] > 1.25f * center[COL_BLACK][3])
      g_cd.dimBlack = true;
    return COL_BLACK;
  }

  // Pita transisi abu-abu sempit (0.92..1.15 * bMid) atau terlalu gelap (< bMin).
  g_colRagu++;
  return COL_NONE;
}
// [WARNA-24] Minimal tiga suara dalam lima pembacaan baru. Satu-dua sampel
// transisi sesaat akibat gelombang spanduk tidak langsung memutus warna navigasi
// yang sudah terkonfirmasi selama mayoritas (>= 3 dari 5) masih bertahan.
ColorId confirmSample(ColorId c) {
  if (!g_cd.valid) {
    clearVotes();
    consecutive = 0;
    candidateColor = COL_NONE;
    return COL_NONE;
  }
  consecutive = c == candidateColor ? (consecutive < 5 ? consecutive + 1 : 5) : 1;
  candidateColor = c;
  voteWindow[voteIndex] = navColor(c) ? c : COL_NONE;
  voteIndex = (voteIndex + 1) % 5;
  neutralVotes = 0;
  if (c == COL_NONE) {
    if (navColor(g_colCur)) {
      for (auto v : voteWindow) if (v == g_colCur) ++neutralVotes;
      if (neutralVotes >= 3) return g_colCur;
    }
    return COL_NONE;
  }
  if (!navColor(c)) {
    // Penanda termasuk merah dan hijau tetap memakai dua sampel berurutan.
    if (consecutive < 2) return COL_NONE;
    clearVotes();
    return c;
  }
  for (auto v : voteWindow) if (v == c) ++neutralVotes;
  return neutralVotes >= 3 ? c : COL_NONE;
}
// [WARNA-10] Satu suara per pembacaan TCS baru. Putus riwayat saat jeda >250 ms.
ColorId stableColor() {
  Raw s;
  if (edurover.colorPoll(s.v[0], s.v[1], s.v[2], s.v[3])) {
    uint32_t now = millis();
    if (now - lastColorMs > 250) colorReset();
    lastColorMs = now;
    g_colCur = confirmSample(classify(s));
  }
  if (millis() - lastColorMs > 250 && lastColorMs) colorReset();
  return g_colCur;
}
// [WARNA-14] Jelaskan hasil sampel tanpa mengubah keputusan sensor.
enum ColorCheck : uint8_t { NO_DATA, INVALID_RAW, LIMIT_D2, CLOSE_PAIR, BOTH_TESTS, WAIT_NEXT, STABLE, DIM_WAIT, DIM_OK, GREEN_REJECT, RGB_REJECT, WAIT_VOTE };
const char *const checkName[] = {"TCS_BASI", "RAW_INVALID", "D2_LIMIT", "SELISIH_KECIL",
                                 "KEDUA_AMBANG", "TUNGGU_2", "STABIL", "HITAM_REDUP_TUNGGU", "HITAM_REDUP_OK", "HIJAU_DITOLAK_RGB", "PENANDA_DITOLAK_RGB", "TUNGGU_3_DARI_5"};
ColorCheck colorCheck(uint32_t now) {
  if (!lastColorMs || now - lastColorMs > 250) return NO_DATA;
  if (g_cd.valid && g_cd.greenRejected) return GREEN_REJECT;
  if (g_cd.valid && g_cd.rgbRejected) return RGB_REJECT;
  if (g_cd.valid && g_cd.dimBlack) return g_colCur == COL_BLACK ? DIM_OK : DIM_WAIT;
  if (g_cd.valid) {
    bool far = g_cd.d[g_cd.nearest] >= g_cd.lim;
    bool closePair = g_cd.spread < margin2;
    if (far && closePair) return BOTH_TESTS;
    if (far) return LIMIT_D2;
    if (closePair) return CLOSE_PAIR;
  }
  if (candidateColor == COL_NONE) return INVALID_RAW;
  if (navColor(candidateColor) && g_colCur == COL_NONE) return WAIT_VOTE;
  return g_colCur == COL_NONE ? WAIT_NEXT : STABLE;
}
// [WARNA-11] Kalibrasi saat diam. Buang satu sampel pertama setelah pemindahan.
void colorCalibrate(int id) {
  if (id < 0 || id > 10)
    return;
  edurover.stopMotors();
  snprintf(g_calMsg, sizeof g_calMsg, "Mengukur %s...", COLOR_NAME[id < 9 ? id : id + 1]);
  if (id >= 9) {
    uint8_t bits = 0;
    for (int i = 0; i < 20; i++) {
      uint8_t b;
      if (!edurover.rawBits(b) || (i && bits != b)) {
        strcpy(g_calMsg, "IR tidak stabil");
        return;
      }
      bits = b;
      delay(5);
    }
    int k = id - 9;
    if ((cal.mask & (1 << (10 - k))) && (bits ^ cal.ir[1 - k]) != 127) {
      strcpy(g_calMsg, "Ada kanal IR sama di hitam dan putih. Periksa komparator.");
      return;
    }
    cal.ir[k] = bits;
  } else {
    Raw buf[NS], s;
    int n = -1;
    uint32_t start = millis();
    while (n < NS && millis() - start < 3000) {
      if (edurover.colorPoll(s.v[0], s.v[1], s.v[2], s.v[3])) {
        for (auto v : s.v)
          if (v >= 10240) {
            strcpy(g_calMsg, "Sensor jenuh");
            return;
          }
        if (n >= 0) {
          buf[n] = s;
        }
        n++;
      }
      delay(1);
    }
    if (n != NS) {
      strcpy(g_calMsg, "Sampel kurang");
      return;
    }
    memcpy(cal.rows[id], buf, sizeof buf);
  }
  cal.mask |= 1 << id;
  colorInit();
  bool saved = saveSamples();
  snprintf(g_calMsg, sizeof g_calMsg, "%s %s | %d/11 | %s", COLOR_NAME[id < 9 ? id : id + 1],
           saved ? "tersimpan" : "gagal simpan", __builtin_popcount(cal.mask),
           colorOK && irOK ? "siap" : "cek kalibrasi");
}
// [WARNA-12] Reset data kalibrasi bersama V26, V27, dan V28 (NVS rover26/samples). Setelah ini START perlu kalibrasi ulang.
void colorResetCal() {
  cal = Calibration{};
  colorInit();
  strcpy(g_calMsg, saveSamples() ? "Kalibrasi dikosongkan" : "Gagal menyimpan reset");
}
// [WARNA-13] Pantau RGBC dan kelas stabil pada Serial Monitor.
void colorTestStep() {
  static uint32_t t = 0;
  stableColor();
  if (millis() - t >= 250) {
    t = millis();
    LOGI("RGBC %u %u %u %u %s\n", edurover.colorLast('R'), edurover.colorLast('G'),
         edurover.colorLast('B'), edurover.colorLast('C'), COLOR_NAME[g_colCur]);
  }
  delay(1);
}

