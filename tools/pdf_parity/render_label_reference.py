"""Render return labels with the OLD code (D:\\trustlab\\api\\documents.py, unmodified).

    python render_label_reference.py <cases.json> <old_repo> <out_dir> <garuda.ttf>

Django settings and DRF are replaced by tiny stand-ins so only ReportLab is needed.
"""
import json
import os
import sys
import types

cases_file, repo, out_dir, font = sys.argv[1:5]

settings = types.SimpleNamespace(THAI_FONT_PATH=font, BASE_DIR=repo)
conf = types.ModuleType('django.conf'); conf.settings = settings
django = types.ModuleType('django'); django.conf = conf
sys.modules['django'] = django
sys.modules['django.conf'] = conf
exc = types.ModuleType('rest_framework.exceptions')
class ValidationError(Exception):
    pass
exc.ValidationError = ValidationError
rf = types.ModuleType('rest_framework'); rf.exceptions = exc
sys.modules['rest_framework'] = rf
sys.modules['rest_framework.exceptions'] = exc

sys.path.insert(0, os.path.join(repo, 'api'))
import documents  # noqa: E402

os.makedirs(out_dir, exist_ok=True)
for case in json.load(open(cases_file, encoding='utf-8')):
    booking = types.SimpleNamespace(**case['booking'])
    job = types.SimpleNamespace(pk=case['job_id'], booking=booking, status=case.get('status', 'completed'),
                                service_package=case.get('service_package', 'cert_15d'), tracking_number=case.get('tracking_number'))
    with open(os.path.join(out_dir, case['name'] + '.pdf'), 'wb') as f:
        f.write(documents.return_label(job))
    print('ok', case['name'])
