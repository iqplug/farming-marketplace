# Whole-engine sweep

`run.sh` checks every way into the site, read from the code (not a hand-made list):

1. **Inventory**: every API file and action, every controller action, every admin action (`inventory.py`).
2. **Access sweep** (`sweep.py`): plants private data for a second buyer and seller B, each value carrying a marker
   (`plant.php`), then calls every API action as a visitor, a buyer and another seller, by GET and POST, pointing every
   id at the victim's orders, messages, payouts and so on. Any marker in a response is a leak; any change to the
   victim's rows is an unauthorised write.
3. **Admin sweep** (`admin_sweep.py`): every admin action, back-office form and admin page, called as a non-staff user.
4. **Bad-input sweep** (`fuzz.py`, `admin_fuzz.py`): every action with empty, long, quoted, script, negative, huge,
   unicode and list values. Any server error, leaked error text or reflected HTML is a failure.
5. **Exceptions**: anything written to `storage/logs/exceptions.log` during the run is a failure.

Local test copy only (`APP_ENV=local`). About 30,000 requests; 15–25 minutes.
