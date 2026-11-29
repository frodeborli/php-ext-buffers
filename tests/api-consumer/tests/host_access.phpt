--TEST--
C API: host access (API 4) - a device buffer read from PHP is downloaded once into a host copy; host writes mark it dirty for the owner to upload; a device write invalidates it
--SKIPIF--
<?php if (!extension_loaded('buffers_api_test')) die('skip needs the buffers_api_test extension'); ?>
--FILE--
<?php
use Buffers\{Buffer, DType, DataView, CpuDevice};
function copies() { return bat_counts()['host_copies']; }

$b = bat_host_buffer(8);                      // bytes 0..7 on BatHostDevice, not host accessible
$v = $b->view(DType::UInt8);
var_dump($b->isHostAccessible(), bat_host_state($b));
var_dump(str_contains(print_r($v, true), '(not host-accessible)'));   // var_dump() does not download

echo "-- reads: one download, then the copy\n";
$c0 = copies();
var_dump($v[3], $v->toArray(), bin2hex($b->toString()), (new DataView($b))->getUint8(5), $v->slice(0, 0, 2)->copy()->toArray());
var_dump($v->convert(DType::Int16)->toArray()[7], $v->to(CpuDevice::get())->toArray()[6]);
var_dump(copies() - $c0, bat_host_state($b));

echo "-- a host write: dirty until the owner uploads\n";
$v[1] = 200;
$dvw = new DataView($b); $dvw->uint8[2] = 201;
var_dump($v[1], $v[2], bat_device_peek($b, 1), bat_host_state($b)['dirty']);
var_dump(bat_upload($b), bat_device_peek($b, 1), bat_device_peek($b, 2), bat_host_state($b), bat_upload($b));
$v->copy($b->view(DType::UInt8));             // the same buffer: into its own copy
var_dump(bat_host_state($b)['dirty']);
bat_upload($b);

echo "-- a device write invalidates: the next read downloads again\n";
bat_device_poke($b, 0, 99);
var_dump(bat_host_state($b));
var_dump($v[0], $v[1], copies() - $c0, bat_host_state($b)['copies']);

echo "-- a failing download throws, keeps nothing, and the next read tries again\n";
bat_invalidate($b);
bat_host_hook(null, true);
try { $v[0]; } catch (Error $e) { echo get_class($e), ': ', $e->getMessage(), "\n"; }
try { $b->toString(); } catch (Error $e) { echo $e->getMessage(), "\n"; }
var_dump(bat_host_state($b)['has_host_copy']);
bat_host_hook(null);
var_dump($v[0]);

echo "-- the download may suspend the fiber; two fibers reading at once keep one copy\n";
$d = bat_host_buffer(4);
$dv = $d->view(DType::UInt8);
bat_host_hook(function () { Fiber::suspend('waiting'); });
$f1 = new Fiber(fn() => $dv[2]);
$f2 = new Fiber(fn() => $dv->toArray());
var_dump($f1->start(), $f2->start(), bat_host_state($d)['has_host_copy']);
$f1->resume(); $f2->resume();
var_dump($f1->getReturn(), $f2->getReturn(), bat_host_state($d));
bat_host_hook(null);

echo "-- BatDevice registers no host access: the error stays\n";
$n = bat_device_buffer(4)->view(DType::UInt8);
try { $n[0]; } catch (Error $e) { echo $e->getMessage(), "\n"; }
unset($v, $b, $d, $dv, $f1, $f2);
echo "done\n";
?>
--EXPECTF--
bool(false)
array(3) {
  ["has_host_copy"]=>
  bool(false)
  ["dirty"]=>
  bool(false)
  ["copies"]=>
  int(0)
}
bool(true)
-- reads: one download, then the copy
int(3)
array(8) {
  [0]=>
  int(0)
  [1]=>
  int(1)
  [2]=>
  int(2)
  [3]=>
  int(3)
  [4]=>
  int(4)
  [5]=>
  int(5)
  [6]=>
  int(6)
  [7]=>
  int(7)
}
string(16) "0001020304050607"
int(5)
array(2) {
  [0]=>
  int(0)
  [1]=>
  int(1)
}
int(7)
int(6)
int(1)
array(3) {
  ["has_host_copy"]=>
  bool(true)
  ["dirty"]=>
  bool(false)
  ["copies"]=>
  int(1)
}
-- a host write: dirty until the owner uploads
int(200)
int(201)
int(1)
bool(true)
bool(true)
int(200)
int(201)
array(3) {
  ["has_host_copy"]=>
  bool(true)
  ["dirty"]=>
  bool(false)
  ["copies"]=>
  int(1)
}
bool(false)
bool(true)
-- a device write invalidates: the next read downloads again
array(3) {
  ["has_host_copy"]=>
  bool(false)
  ["dirty"]=>
  bool(false)
  ["copies"]=>
  int(1)
}
int(99)
int(200)
int(2)
int(2)
-- a failing download throws, keeps nothing, and the next read tries again
Error: bat: the download failed
bat: the download failed
bool(false)
int(99)
-- the download may suspend the fiber; two fibers reading at once keep one copy
string(7) "waiting"
string(7) "waiting"
bool(false)
int(2)
array(4) {
  [0]=>
  int(0)
  [1]=>
  int(1)
  [2]=>
  int(2)
  [3]=>
  int(3)
}
array(3) {
  ["has_host_copy"]=>
  bool(true)
  ["dirty"]=>
  bool(false)
  ["copies"]=>
  int(1)
}
-- BatDevice registers no host access: the error stays
Cannot access the elements of a tensor on device cuda:5: its memory is not host accessible; transfer to the host first with to()
done
