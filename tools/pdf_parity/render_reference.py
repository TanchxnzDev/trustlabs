"""
Render certificate PDFs with the OLD Django code (D:\\trustlab\\api\\pdf_generator.py, unmodified)
from the JSON cases written by export_cases.php.

    python render_reference.py <cases.json> <old_repo_dir> <out_dir>

Needs: reportlab==5.0.1 qrcode==8.2 pillow==12.3.0 Django==6.1 (the old requirements.txt).
"""
import datetime
import json
import os
import sys
from pathlib import Path
from types import SimpleNamespace


def main():
    cases_file, old_repo, out_dir = sys.argv[1], Path(sys.argv[2]), Path(sys.argv[3])
    data = json.loads(Path(cases_file).read_text(encoding='utf-8'))
    out_dir.mkdir(parents=True, exist_ok=True)

    import django
    from django.conf import settings
    settings.configure(
        BASE_DIR=old_repo,
        PUBLIC_SITE_URL=data['public_site_url'],
        USE_TZ=True,
        TIME_ZONE='Asia/Bangkok',
        INSTALLED_APPS=[],
    )
    django.setup()
    sys.path.insert(0, str(old_repo))
    from django.utils import timezone as real_tz
    import api.pdf_generator as gen

    fixed_now = datetime.datetime.fromisoformat(data['now'])

    class FixedTZ:
        @staticmethod
        def now():
            return fixed_now

        localtime = staticmethod(real_tz.localtime)

    gen.timezone = FixedTZ

    for case in data['cases']:
        photos = []
        for p in case['photos']:
            photo = SimpleNamespace(path=p['path'] or 'C:/does/not/exist.jpg')
            photos.append(SimpleNamespace(id=p['id'], photo_type=p['photo_type'], photo=photo))

        class Photos:
            def all(self, _p=photos):
                return list(_p)

        job = SimpleNamespace(**{k: v for k, v in case['job'].items() if k != 'has_booking'})
        job.id = case['id']
        job.booking = SimpleNamespace(photos=Photos()) if case['job']['has_booking'] else None
        cert = SimpleNamespace(
            id=case['id'],
            cert_code=case['cert_code'],
            cert_status=case['cert_status'],
            created_at=datetime.datetime.fromisoformat(case['created_at']),
            expires_at=datetime.datetime.fromisoformat(case['expires_at']) if case['expires_at'] else None,
            validity_days=case['validity_days'],
            selected_photos=case['selected_photos'],
            job=job,
        )
        pdf = gen.generate_certificate_pdf(cert).getvalue()
        (out_dir / f"{case['name']}.pdf").write_bytes(pdf)
        print('rendered', case['name'])


if __name__ == '__main__':
    main()
