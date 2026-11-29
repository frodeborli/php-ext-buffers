# Changelog

## 0.2.0-beta2

- C API 4: host access to device buffers. An extension that owns a device class registers a host-access function
  (`buffers_register_host_access()`); PHP code then reads and writes that device's buffers through a host copy made on the first host
  read and kept until the owner invalidates it (`buffers_buffer_invalidate_host_copy()`). Host writes mark the copy dirty; the owner
  uploads it and calls `buffers_buffer_host_copy_uploaded()`. `buffers_buffer_host_copies()` counts the copies, and
  `buffers_buffer_info` gains `has_host_copy`, `host_copy_dirty` and `host_copy` (appended). The function may suspend the reading fiber.
  Devices without one behave as before. See README, "Host access".
- `Tensor::to(CpuDevice::get())` of a device buffer uses its host copy (one that exists, or a new one when the device registers no transfer).
- API rule written down in `php_buffers_api.h`: the API only grows; an extension built for version n runs with n or later.

## 0.2.0-beta1

- See the git history up to ee52957.
