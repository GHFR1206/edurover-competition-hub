#pragma once

#include <stdint.h>
#include <math.h>
namespace edu {
enum Kind { ZERO, TRACK, LEFT, RIGHT, CROSS, CHECK };
struct Reading {
  Kind kind;
  float e;
};
struct Pwm {
  int l, r;
};

// [IR-01] Dekode S1 (bit tertinggi, kiri) sampai S7 (kanan).
// Nilai e hanya sah pada TRACK. Pola terpisah tidak boleh dirata-ratakan.
inline Reading decode(unsigned bits, bool wide = false) {
  int n = 0, sum = 0;
  for (int i = 0; i < 7; i++)
    if (bits & (64u >> i)) {
      n++;
      sum += i - 3;
    }
  if (!n)
    return {ZERO, 0};
  if (n >= 6 || (n >= 5 && (bits & 65) == 65))
    return {CROSS, 0};
  if (n == 1 || (n == 2 && (bits & (bits >> 1))) ||
      (wide && (bits == 14 || bits == 28 || bits == 56)))
    return {TRACK, float(sum) / n};
  if (bits == 112 || bits == 120 || bits == 124)
    return {LEFT, 0};
  if (bits == 7 || bits == 15 || bits == 31)
    return {RIGHT, 0};
  if (wide) {
    bool leftWing  = (bits & 0x60) != 0; // IR1..IR2
    bool rightWing = (bits & 0x03) != 0; // IR6..IR7
    if (leftWing && rightWing && n >= 3)
      return {CROSS, 0};
    if (leftWing && !rightWing && n >= 3)
      return {LEFT, 0};
    if (rightWing && !leftWing && n >= 3)
      return {RIGHT, 0};
  }
  return {CHECK, 0};
}
// [IR-02] Batasi nilai sebelum masuk fungsi keanggotaan atau PWM.
inline float clip(float v, float lo, float hi) {
  return v < lo ? lo : v > hi ? hi : v;
}
// [IR-03] Sugeno orde nol. Tiap pasangan pusat menyumbang satu dari 25 aturan.
inline float fuzzy(float E, float D) {
  float x = clip(E / 1.5f, -2, 2), y = clip(D / .5f, -2, 2), w = 0, z = 0;
  for (int i = -2; i <= 2; i++)
    for (int j = -2; j <= 2; j++) {
      float a = fmaxf(0, 1 - fabsf(x - i)) * fmaxf(0, 1 - fabsf(y - j));
      w += a;
      z += a * 40 * clip(i + j, -2, 2);
    }
  return z / w;
}
struct Steering {
  bool valid = false;
  float E = 0, D = 0, u = 0;
  // [IR-04] Sampel pertama sesudah manuver tidak menghasilkan lonjakan turunan.
  Pwm track(float e, bool black, float base, int trimL = 0, int trimR = 0, bool adaptive = false) {
    float prev = E;
    E = valid ? .4f * e + .6f * prev : e;
    D = valid ? E - prev : 0;
    valid = true;
    u = fuzzy(E, D);
    // Kecepatan memakai posisi mentah, koreksi memakai posisi tersaring.
    float v = base * (black ? (e == 0          ? 1
                               : fabsf(e) <= 1 ? .85f
                                               : .60f)
                            : (e == 0          ? .75f
                               : fabsf(e) <= 1 ? .70f
                                               : .45f));
    if (adaptive) {
      // Gabungkan error tersaring dan mentah sebagai perkiraan kebutuhan belok.
      // Redam lonjakan D tunggal, pertahankan koreksi saat sisi tetap terlihat.
      float bend = clip((.65f * fabsf(E) + .35f * fabsf(e)) / 3.f, 0, 1);
      v = base * (1.f - .36f * bend);
      u = fuzzy(E, D * (.55f + .35f * bend)) * (.78f + .22f * bend);
      // Perlambat roda dalam tanpa memotong seluruh koreksi di tikungan.
      v = fmaxf(v, fabsf(u) * .5f + 30.f);
      u = clip(u, -v, v);
    }
    return {int(nearbyintf(clip(v + u + trimL, 0, 255))), int(nearbyintf(clip(v - u + trimR, 0, 255)))};
  }
};
} // namespace edu

