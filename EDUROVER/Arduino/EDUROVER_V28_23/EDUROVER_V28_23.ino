
#include <Arduino.h>
#ifndef CONFIG_IDF_TARGET_ESP32S3
#error Select ESP32-S3
#endif
namespace arena {
struct Point { int dir; float cm; };
bool boot(int pwm,float cm,float pct);
bool driveInit();
bool powerInit();
bool colorInitBoard();
bool checkHardware();
bool route1(Point p0,Point p1,Point p2,Point p3,Point p4);
bool route2(Point p0,Point p1,Point p2,Point p3,Point p4);
bool route3(Point p0,Point p1,Point p2);
bool route4(Point p0,Point p1,Point p2,Point p3,Point p4,Point p5,Point p6);
bool route5(Point p0,Point p1,Point p2,Point p3,Point p4);
bool route6(Point p0,Point p1,Point p2,Point p3);
bool website();
bool service();
bool stopGate();
bool startGate();
bool mode();
bool clock5();
bool readIR();
bool readColor();
bool encoders();
bool safety();
bool navigate();
bool motors();
bool gripper();
bool report();
bool record();
bool finish();
uint32_t ragu(); int color(); int step(); int score(); int checkpoint(); float distance(); bool carrying(); bool finished();
}

enum ColorId : uint8_t;
enum ColorCheck : uint8_t;
struct Raw;
struct EduEvent;
struct RunSample;
/*!
 * MindPlus
 * DFRobot, ESP32-S3
 */


// Atur PWM, jarak maju dan skala di boot. Setiap titik berisi arah dan cm.
// Kanan = 1, kiri = -1, lurus = 0. Jarak 0 menunggu simpang.
void setup() {
  if (!arena::boot(105, 2, 100)) return;
  if (!arena::driveInit()) return;
  if (!arena::powerInit()) return;
  if (!arena::colorInitBoard()) return;
  if (!arena::checkHardware()) return;
  if (!arena::route1({1, 15.20f}, {-1, 16.50f}, {1, 13.00f}, {-1, 22.00f}, {0, 18.00f})) return;
  if (!arena::route2({1, 0.00f}, {0, 13.50f}, {-1, 9.20f}, {-1, 156.50f}, {-1, 21.00f})) return;
  if (!arena::route3({1, 35.30f}, {1, 0.00f}, {1, 0.00f})) return;
  if (!arena::route4({0, 45.00f}, {1, 24.50f}, {1, 73.00f}, {1, 17.10f}, {-1, 0.00f}, {1, 85.80f}, {-1, 22.00f})) return;
  if (!arena::route5({-1, 23.30f}, {1, 19.60f}, {1, 15.50f}, {-1, 16.50f}, {1, 30.30f})) return;
  if (!arena::route6({1, 0.00f}, {-1, 23.50f}, {-1, 0.00f}, {0, 23.50f})) return;
  if (!arena::website()) return;
}
void loop() {
  if (!arena::service()) return;
  if (!arena::stopGate()) return;
  if (!arena::startGate()) return;
  if (!arena::mode()) return;
  if (!arena::clock5()) return;
  if (!arena::readIR()) return;
  if (!arena::readColor()) return;
  if (!arena::encoders()) return;
  if (!arena::safety()) return;
  if (!arena::navigate()) return;
  if (!arena::motors()) return;
  if (!arena::gripper()) return;
  if (!arena::report()) return;
  if (!arena::record()) return;
  if (!arena::finish()) return;
}

#include "Arena.h"
