# PDF parity check (old ReportLab vs new PHP)

Renders the certificate PDF with the **old Django code** (`D:\trustlab\api\pdf_generator.py`, unmodified)
and with the **new PHP code** from the same data, then compares them as images and by text position.

## One-time setup

A Python virtual environment with the old backend's PDF libraries (from its `requirements.txt`) plus PyMuPDF:

```powershell
python -m venv C:\pdfref
```

```powershell
C:\pdfref\Scripts\python.exe -m pip install "reportlab==5.0.1" "qrcode==8.2" "pillow==12.3.0" "Django==6.1" pymupdf
```

## Run

```powershell
php tools/pdf_parity/export_cases.php C:\parity\cases.json
```

```powershell
C:\pdfref\Scripts\python.exe tools/pdf_parity/render_reference.py C:\parity\cases.json D:\trustlab C:\parity\old
```

```powershell
php tools/pdf_parity/render_new.php C:\parity\cases.json C:\parity\new
```

```powershell
C:\pdfref\Scripts\python.exe tools/pdf_parity/compare.py C:\parity\old C:\parity\new C:\parity\diff
```

`compare.py` prints the share of changed pixels per case and every text run whose position, size or
content differs; `diff/<case>_diff.png` marks changed pixels in red.

## Result (1 Dec 2026, 10 cases from the imported data)

| Case | Pixels changed | Text differences |
|---|---|---|
| authentic 90d / 15d, expired by date, inconclusive, no photo files, fallback photo selection, no booking + long text, status expired | 0.001% | none |
| revoked | 0.001% | Thai line now readable (old printed boxes: decision D3) |
| fake (serial number starts with a stray Thai tone mark in the data) | 0.046% | the mark is drawn with Garuda instead of a box |

QR codes match python-qrcode module for module for all 57 certificate URLs plus 40 numeric ids.

## Return label

```powershell
C:\pdfref\Scripts\python.exe -I tools/pdf_parity/render_label_reference.py C:\parity\labels.json D:\trustlab C:\parity\label-old resources\fonts\Garuda.ttf
```

```powershell
php tools/pdf_parity/render_label_new.php C:\parity\labels.json C:\parity\label-new
```

```powershell
C:\pdfref\Scripts\python.exe tools/pdf_parity/compare.py C:\parity\label-old C:\parity\label-new C:\parity\label-diff
```

`labels.json` is a list of `{"name", "job_id", "tracking_number", "booking": {delivery_method, return_address_name, return_phone, return_address_detail, return_subdistrict, return_district, return_province, return_postal_code}}`.
Result (1 Dec 2026, short Thai / long Thai / long English address): every line at the same position, 0.006–0.066 % pixels (Thai tone marks are lowered so they do not overlap vowels, as on the certificate).
