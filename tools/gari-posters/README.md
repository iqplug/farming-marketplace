# Posters for the "From cassava to gari" story

Phones and data-saver users see still pictures of the 3D scene (assets/images/gari/{wide,small}-N.webp).
After changing assets/js/gari-story.js, render them again:

1. Copy harness.html to the site root as gari-harness.html (it imports /assets/js/gari-story.js). Remove it afterwards.
2. `python3 shoot.py 1280 600 /tmp/wide png side` and `python3 shoot.py 800 600 /tmp/small png center`
   (needs Playwright + Chromium; edit the URL in shoot.py if the site is not on 127.0.0.1:8110).
3. Convert each PNG (s0 to s9) to WebP at quality ~62 (52 for step 0) and save as assets/images/gari/wide-N.webp and small-N.webp.
