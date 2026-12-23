# Changelog

## 5.12.1

- Appointment click tracking: when the Appointments URL includes a `#fragment` or a `?query`, only links that carry it count as appointment clicks. With `/contact/#appointment`, plain `/contact/` links no longer count. An Appointments URL without either works as before.
