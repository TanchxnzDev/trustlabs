"""Render the daily report PDF with the OLD code (D:\\trustlab\\api\\pdf_generator.py, unmodified).

    python render_report.py <cases.json> <old_repo> <out_dir>

cases.json: [{"name", "date", "stats": {...}}]. "Generated At" is frozen to 02/12/2026 10:00 so the
pages can be compared with render_report_new.php.
"""
import datetime
import json
import os
import sys
import types

cases_file, repo, out_dir = sys.argv[1:4]
from django.conf import settings  # noqa: E402
settings.configure(BASE_DIR=repo, USE_TZ=True, TIME_ZONE='Asia/Bangkok')
sys.path.insert(0, repo)
from api import pdf_generator  # noqa: E402


class FrozenDateTime(datetime.datetime):
    @classmethod
    def now(cls, tz=None):
        return cls(2026, 12, 2, 10, 0)


pdf_generator.datetime = types.SimpleNamespace(datetime=FrozenDateTime, date=datetime.date, timedelta=datetime.timedelta)
os.makedirs(out_dir, exist_ok=True)
for case in json.load(open(cases_file, encoding='utf-8')):
    with open(os.path.join(out_dir, case['name'] + '.pdf'), 'wb') as f:
        f.write(pdf_generator.generate_daily_report_pdf(case['stats'], case['date']).getvalue())
    print('ok', case['name'])
