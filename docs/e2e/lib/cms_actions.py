"""High-level Opaque-Box CMS & Public Form helper actions built atop AdminDriver and HttpClient."""
from __future__ import annotations

import json
import os
from pathlib import Path
import subprocess
from typing import Any

from .admin_driver import AdminDriver
from .harness import (
    ALL_LANGS,
    E2EHarness,
    HttpClient,
    HttpResponse,
    extract_csrf_token,
    future_iso_date,
    past_iso_date,
)


def normalize_uploaded_paths(upload_json: dict[str, Any]) -> tuple[str, str, str]:
    """Return (filename, catalog_img_rel, assets_img_rel) from an upload API JSON response.

    - `catalog_img_rel` is relative to `assets/images/` (e.g. `uploads/e2e_upload_xxx.jpg`).
    - `assets_img_rel` is relative to `assets/` (e.g. `images/uploads/e2e_upload_xxx.jpg`).
    """
    candidates: list[str] = []
    search_dicts = [upload_json]
    for sub in ("data", "file", "media", "item", "result"):
        if isinstance(upload_json.get(sub), dict):
            search_dicts.append(upload_json[sub])

    for d in search_dicts:
        for k in ("path", "catalogImg", "rel_path", "img", "src", "url", "webp", "filename", "name"):
            v = d.get(k)
            if isinstance(v, str) and v.strip():
                candidates.append(v.strip())

    assert candidates, f"Upload response did not include any file path field: {upload_json!r}"
    raw = candidates[0].lstrip("/")
    if raw.startswith("http://") or raw.startswith("https://"):
        idx = raw.find("/assets/")
        if idx >= 0:
            raw = raw[idx + 1 :]
    if raw.startswith("assets/"):
        raw = raw[len("assets/") :]
    if raw.startswith("images/"):
        assets_rel = raw
        cat_rel = raw[len("images/") :]
    elif raw.startswith("uploads/"):
        cat_rel = raw
        assets_rel = "images/" + raw
    else:
        fname = Path(raw).name
        cat_rel = f"uploads/{fname}"
        assets_rel = f"images/uploads/{fname}"

    filename = Path(assets_rel).name
    return filename, cat_rel, assets_rel


def save_catalog_item(
    admin: AdminDriver,
    client: HttpClient,
    csrf: str,
    item_id: str,
    fields: dict[str, Any],
    *,
    is_new: bool = False,
    assert_purge: bool = True,
) -> HttpResponse:
    item_obj = {"id": item_id, **fields}
    payload = {
        "id": item_id,
        "item_id": item_id,
        "item": item_obj,
        **fields,
    }
    candidates = (
        [
            "catalog.create_item",
            "catalog.save_item",
            "catalog.create",
            "catalog.save",
            "catalog.upsert_item",
            "catalog.add_item",
        ]
        if is_new
        else [
            "catalog.save_item",
            "catalog.update_item",
            "catalog.save",
            "catalog.upsert_item",
            "catalog.update",
        ]
    )
    _, resp = admin.api_post(client, csrf, candidates, payload, assert_purge=assert_purge)
    return resp


def save_item_seo(
    admin: AdminDriver,
    client: HttpClient,
    csrf: str,
    item_id: str,
    seo_fields: dict[str, Any],
) -> HttpResponse:
    i18n_by_lang: dict[str, dict[str, Any]] = {}
    raw_i18n = seo_fields.get("i18n")
    if isinstance(raw_i18n, dict):
        for lg, blk in raw_i18n.items():
            if lg in ALL_LANGS and isinstance(blk, dict):
                i18n_by_lang[lg] = dict(blk)

    per_lang_fields = (
        "h1",
        "meta_title",
        "meta_desc",
        "aeo_answer",
        "overview",
        "specs",
        "steps",
        "included",
        "excluded",
        "ideal_for",
        "faqs",
    )
    for field_name in per_lang_fields:
        f_val = seo_fields.get(field_name)
        if isinstance(f_val, dict):
            for lg, val in f_val.items():
                if lg in ALL_LANGS:
                    i18n_by_lang.setdefault(lg, {})[field_name] = val

    enriched_seo: dict[str, Any] = dict(seo_fields)
    if i18n_by_lang:
        enriched_seo["i18n"] = i18n_by_lang

    payload: dict[str, Any] = {
        "id": item_id,
        "item_id": item_id,
        "seo": enriched_seo,
        "items": {item_id: enriched_seo},
        **enriched_seo,
    }
    if i18n_by_lang:
        payload["i18n"] = i18n_by_lang

    specific_candidates = [
        "catalog.save_item_seo",
        "catalog.save_seo",
        "content.save_item_seo",
        "content.save_trip_faqs",
        "content.item_seo_save",
        "content.save_seo",
    ]
    try:
        _, resp = admin.api_post(client, csrf, specific_candidates, payload, assert_purge=True)
        return resp
    except AssertionError as exc:
        if not str(exc).startswith("None of candidate POST actions"):
            raise

    # Last-resort fallback ONLY if catalog.save_item / catalog.save genuinely writes items_seo.json
    seo_file = admin.harness.cms_dir / "items_seo.json"
    pre_seo = seo_file.read_text(encoding="utf-8") if seo_file.is_file() else ""
    _, resp = admin.api_post(
        client,
        csrf,
        ["catalog.save_item", "catalog.save"],
        payload,
        assert_purge=True,
    )
    post_seo = seo_file.read_text(encoding="utf-8") if seo_file.is_file() else ""
    assert post_seo != "" and post_seo != pre_seo and item_id in post_seo, (
        f"Fallback catalog.save_item did not update items_seo.json for {item_id!r}; dedicated *_item_seo action required"
    )
    return resp


def save_translations(
    admin: AdminDriver,
    client: HttpClient,
    csrf: str,
    lang: str,
    mapping: dict[str, str],
) -> HttpResponse:
    payload: dict[str, Any] = {
        "lang": lang,
        "strings": mapping,
        "translations": mapping,
        "entries": mapping,
        "by_lang": {lang: mapping},
    }
    if len(mapping) == 1:
        k, v = next(iter(mapping.items()))
        payload["key"] = k
        payload["value"] = v
    candidates = [
        "content.save_translations",
        "content.translations_save",
        "content.save_strings",
        "content.save_i18n",
        "content.save_translation",
        "content.save_hero",
        "content.save",
    ]
    _, resp = admin.api_post(client, csrf, candidates, payload, assert_purge=True)
    return resp


def save_promo_banner(
    admin: AdminDriver,
    client: HttpClient,
    csrf: str,
    theme: str,
    cfg: dict[str, Any],
) -> HttpResponse:
    i18n_by_lang: dict[str, dict[str, str]] = {}
    raw_i18n = cfg.get("i18n")
    if isinstance(raw_i18n, dict):
        for lg, blk in raw_i18n.items():
            if lg in ALL_LANGS and isinstance(blk, dict):
                i18n_by_lang[lg] = {str(k): str(v) for k, v in blk.items() if v is not None}

    for field_name in ("badge", "title", "desc", "cta"):
        f_val = cfg.get(field_name)
        if isinstance(f_val, dict):
            for lg, val in f_val.items():
                if lg in ALL_LANGS and isinstance(val, str):
                    i18n_by_lang.setdefault(lg, {})[field_name] = val

    enriched_cfg: dict[str, Any] = dict(cfg)
    if i18n_by_lang:
        enriched_cfg["i18n"] = i18n_by_lang

    banner_obj = {"theme": theme, **enriched_cfg}
    payload: dict[str, Any] = {
        "theme": theme,
        "id": theme,
        "banner_id": theme,
        "banner": banner_obj,
        "banners": {theme: enriched_cfg},
        "themes": {theme: enriched_cfg},
        **enriched_cfg,
    }
    candidates = [
        "content.save_banner",
        "content.save_banners",
        "content.banners_save",
        "content.banner_save",
        "content.update_banner",
        "content.save",
    ]
    _, resp = admin.api_post(client, csrf, candidates, payload, assert_purge=True)
    return resp


def save_guide(
    admin: AdminDriver,
    client: HttpClient,
    csrf: str,
    slug: str,
    guide_data: dict[str, Any],
) -> HttpResponse:
    guide_obj = {"slug": slug, **guide_data}
    payload = {
        "slug": slug,
        "id": slug,
        "guide": guide_obj,
        **guide_data,
    }
    candidates = [
        "content.save_guide",
        "content.guide_save",
        "content.create_guide",
        "content.upsert_guide",
        "content.save_guides",
        "content.guides_save",
    ]
    _, resp = admin.api_post(client, csrf, candidates, payload, assert_purge=True)
    return resp


def _read_php_data_json(harness: E2EHarness, rel_php_path: str) -> dict[str, Any]:
    """Read-only baseline PHP data loader (with hermetic CMS env) for non-destructive collection/FAQ merges."""
    env = {
        **dict(os.environ),
        "SC_CMS_STORAGE_DIR": str(harness.cms_dir),
        "SC_SECRETS_FILE": str(harness.secrets_file),
        "LEADS_STORAGE_DIR": str(harness.storage_dir),
        "GOOGLE_REVIEWS_CACHE_FILE": str(harness.gbp_cache_file),
    }
    target = str(harness.repo_root / rel_php_path)
    code = (
        f"require_once {json.dumps(str(harness.repo_root / 'includes' / 'bootstrap.php'))}; "
        f"$d = require {json.dumps(target)}; "
        "echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);"
    )
    try:
        out = subprocess.check_output(["php", "-r", code], env=env, text=True, timeout=5.0)
        parsed = json.loads(out)
        return parsed if isinstance(parsed, dict) else {}
    except BaseException:
        return {}


def save_faq_hub_entry(
    admin: AdminDriver,
    client: HttpClient,
    csrf: str,
    category: str,
    qa_by_lang: dict[str, dict[str, str]],
) -> HttpResponse:
    """Add or update a Q&A entry on standalone `/faq` (`faq_hub`) across languages."""
    existing_hub: dict[str, Any] = {}
    try:
        _, r_get = admin.api_get(
            client,
            [
                "content.get_faq_hub",
                "content.faq_hub",
                "content.get_faqs",
                "content.list_faqs",
                "content.init",
                "content.get",
            ],
            {"section": "faq_hub"},
        )
        if r_get.status == 200:
            data = r_get.json()
            if isinstance(data, dict):
                sub_data = data.get("data") if isinstance(data.get("data"), dict) else {}
                for candidate_hub in (
                    data.get("faq_hub"),
                    data.get("hub"),
                    sub_data.get("faq_hub"),
                    sub_data.get("hub"),
                    {"categories": data["categories"]} if isinstance(data.get("categories"), dict) else None,
                    {"categories": sub_data["categories"]} if isinstance(sub_data.get("categories"), dict) else None,
                ):
                    if isinstance(candidate_hub, dict) and isinstance(candidate_hub.get("categories"), dict):
                        existing_hub = candidate_hub
                        break
    except BaseException:
        existing_hub = {}

    if not isinstance(existing_hub.get("categories"), dict) or not existing_hub["categories"]:
        existing_hub = _read_php_data_json(admin.harness, "data/faq_hub_i18n.php")

    en_qa = qa_by_lang.get("en") or next(iter(qa_by_lang.values()))
    new_faq: dict[str, Any] = {
        "q": {lg: qa_by_lang.get(lg, en_qa)["q"] for lg in ALL_LANGS},
        "a": {lg: qa_by_lang.get(lg, en_qa)["a"] for lg in ALL_LANGS},
    }

    merged_hub: dict[str, Any] = dict(existing_hub) if isinstance(existing_hub, dict) else {}
    raw_cats = merged_hub.get("categories")
    cats: dict[str, Any] = dict(raw_cats) if isinstance(raw_cats, dict) else {}
    raw_cat = cats.get(category)
    if isinstance(raw_cat, dict):
        cat_obj: dict[str, Any] = dict(raw_cat)
    else:
        cat_obj = {"icon": "❓", "label": {"en": category.capitalize()}, "faqs": []}

    existing_faqs = (
        list(cat_obj["faqs"])
        if isinstance(cat_obj.get("faqs"), list)
        else (list(cat_obj["items"]) if isinstance(cat_obj.get("items"), list) else [])
    )
    cat_obj["faqs"] = [new_faq, *existing_faqs]
    cats[category] = cat_obj
    merged_hub["categories"] = cats

    i18n_item = {
        "category": category,
        "cat": category,
        "q": new_faq["q"],
        "a": new_faq["a"],
        "i18n": {lg: qa_by_lang.get(lg, en_qa) for lg in ALL_LANGS},
    }
    payload: dict[str, Any] = {
        "category": category,
        "cat": category,
        "faq": new_faq,
        "entry": i18n_item,
        "item": i18n_item,
        "q": new_faq["q"],
        "a": new_faq["a"],
        "qa_by_lang": qa_by_lang,
        "faq_hub": merged_hub,
        "categories": merged_hub["categories"],
    }

    candidates = [
        "content.add_faq_hub_item",
        "content.save_faq_hub_item",
        "content.save_faq_item",
        "content.save_faq_hub",
        "content.faq_hub_save",
        "content.save_faqs",
        "content.save_faq",
    ]
    _, resp = admin.api_post(client, csrf, candidates, payload, assert_purge=True)
    return resp


def save_gallery_collection_photo(
    admin: AdminDriver,
    client: HttpClient,
    csrf: str,
    collection_id: str,
    photo_item: dict[str, Any],
    *,
    team_member: dict[str, Any] | None = None,
) -> HttpResponse:
    """Append a photo to a fleet/dive-center album collection without clobbering baseline photos or media[9]."""
    existing_col: dict[str, Any] = {}
    try:
        _, r_get = admin.api_get(
            client,
            [
                "media.get_gallery",
                "media.gallery",
                "media.get_collections",
                "media.get",
                "media.list",
                "media.init",
            ],
        )
        if r_get.status == 200:
            body = r_get.json()
            if isinstance(body, dict):
                sub = body.get("data") if isinstance(body.get("data"), dict) else {}
                raw_cols = (
                    body.get("collections")
                    or (body.get("gallery", {}) if isinstance(body.get("gallery"), dict) else {}).get("collections")
                    or sub.get("collections")
                    or (sub.get("gallery", {}) if isinstance(sub.get("gallery"), dict) else {}).get("collections")
                )
                if isinstance(raw_cols, dict) and isinstance(raw_cols.get(collection_id), dict):
                    existing_col = dict(raw_cols[collection_id])
                elif isinstance(raw_cols, list):
                    for entry in raw_cols:
                        if isinstance(entry, dict) and entry.get("id") == collection_id:
                            existing_col = dict(entry)
                            break
    except BaseException:
        existing_col = {}

    if not isinstance(existing_col.get("photos"), list) or not existing_col["photos"]:
        base_gal = _read_php_data_json(admin.harness, "data/gallery_team.php")
        raw_cols = base_gal.get("collections")
        if isinstance(raw_cols, list):
            for entry in raw_cols:
                if isinstance(entry, dict) and entry.get("id") == collection_id:
                    existing_col = dict(entry)
                    break
        elif isinstance(raw_cols, dict) and isinstance(raw_cols.get(collection_id), dict):
            existing_col = dict(raw_cols[collection_id])

    base_photos = list(existing_col.get("photos")) if isinstance(existing_col.get("photos"), list) else []
    new_src = str(photo_item.get("src") or "")
    merged_photos = [p for p in base_photos if isinstance(p, dict) and p.get("src") != new_src]
    merged_photos.append(photo_item)

    col_payload: dict[str, Any] = {
        "id": collection_id,
        "photos": merged_photos,
    }
    payload: dict[str, Any] = {
        "collection": collection_id,
        "collection_id": collection_id,
        "id": collection_id,
        "album": collection_id,
        "vessel": collection_id,
        "photo": photo_item,
        "media_item": photo_item,
        "item": photo_item,
        "photos": merged_photos,
        "collections": {collection_id: col_payload},
    }
    if team_member is not None:
        payload["team_member"] = team_member

    candidates = [
        "media.add_collection_photo",
        "media.add_gallery_photo",
        "media.add_gallery_item",
        "media.save_collection",
        "media.save_gallery_item",
        "media.save_album",
        "media.save_gallery_team",
        "media.save_gallery",
        "media.gallery_save",
        "media.save",
    ]
    _, resp = admin.api_post(client, csrf, candidates, payload, assert_purge=True)
    return resp


def save_reviews_config(
    admin: AdminDriver,
    client: HttpClient,
    csrf: str,
    *,
    review_count: int | None = None,
    rating: float | None = None,
    featured_review: dict[str, Any] | None = None,
    assert_purge: bool = True,
) -> HttpResponse:
    payload: dict[str, Any] = {}
    if review_count is not None or rating is not None:
        payload["manual_override"] = True
    if review_count is not None:
        payload["review_count"] = review_count
        payload["count"] = review_count
    if rating is not None:
        payload["rating"] = rating
    if featured_review is not None:
        payload["review"] = featured_review
        payload["featured_review"] = featured_review
        payload["reviews"] = [featured_review]

    review_only_candidates = [
        "reviews.add_review",
        "reviews.save_review",
        "reviews.save_featured",
        "reviews.save_reviews",
        "reviews.save_seed",
        "reviews.save",
        "reviews.update",
    ]
    config_candidates = [
        "reviews.save_config",
        "reviews.update_count",
        "reviews.save_settings",
        "reviews.save",
        "reviews.update",
    ]

    candidates = (
        review_only_candidates
        if featured_review is not None and review_count is None and rating is None
        else config_candidates
    )
    _, resp = admin.api_post(client, csrf, candidates, payload, assert_purge=assert_purge)

    # If BOTH count/rating AND featured_review were passed, verify featured_review persisted or call add_review action
    if featured_review is not None and (review_count is not None or rating is not None) and resp.status == 200:
        rev_text = str(featured_review.get("text") or "").strip()
        if rev_text:
            cms_rev_file = admin.harness.cms_dir / "reviews.json"
            seed_rev_file = admin.harness.repo_root / "storage" / "google_reviews_seed.json"
            persisted = (
                (cms_rev_file.is_file() and rev_text in cms_rev_file.read_text(encoding="utf-8", errors="replace"))
                or (seed_rev_file.is_file() and rev_text in seed_rev_file.read_text(encoding="utf-8", errors="replace"))
                or (rev_text in admin.harness.new_client().get("/").text)
            )
            if not persisted:
                rev_payload = {
                    "review": featured_review,
                    "featured_review": featured_review,
                    "reviews": [featured_review],
                    **featured_review,
                }
                try:
                    admin.api_post(
                        client,
                        admin.csrf_token or csrf,
                        [
                            "reviews.add_review",
                            "reviews.save_review",
                            "reviews.save_featured",
                            "reviews.save_reviews",
                            "reviews.save_seed",
                        ],
                        rev_payload,
                        assert_purge=assert_purge,
                    )
                except AssertionError as exc:
                    if not str(exc).startswith("None of candidate POST actions"):
                        raise

    return resp


def save_hotel_entry(
    admin: AdminDriver,
    client: HttpClient,
    csrf: str,
    hotel: dict[str, Any],
    *,
    zone_updates: dict[str, dict[str, Any]] | None = None,
    assert_purge: bool = True,
) -> HttpResponse:
    payload: dict[str, Any] = {
        "hotel": hotel,
        "hotels": [hotel],
        "replace_hotels": False,
        "name": hotel.get("name", ""),
        "zone": hotel.get("zone", ""),
        "kw": hotel.get("kw", ""),
        "onsite": bool(hotel.get("onsite", False)),
    }
    if zone_updates:
        payload["zones"] = zone_updates
        payload["zone_updates"] = zone_updates

    candidates = [
        "hotels.save_hotel",
        "hotels.add_hotel",
        "hotels.upsert_hotel",
        "hotels.save",
        "reviews.save_hotel",
        "reviews.save_hotels",
    ]
    _, resp = admin.api_post(client, csrf, candidates, payload, assert_purge=assert_purge)

    if zone_updates and resp.status == 200:
        hz_file = admin.harness.cms_dir / "hotel_zones.json"
        hz_txt = hz_file.read_text(encoding="utf-8", errors="replace") if hz_file.is_file() else ""
        expected_pickups = [
            str(zcfg.get("pickup")).strip()
            for zcfg in zone_updates.values()
            if isinstance(zcfg, dict) and zcfg.get("pickup")
        ]
        zones_persisted = bool(expected_pickups) and all(pk in hz_txt for pk in expected_pickups)
        if not zones_persisted:
            first_zone, first_zcfg = next(iter(zone_updates.items()))
            zone_payload: dict[str, Any] = {
                "zones": zone_updates,
                "zone_updates": zone_updates,
                "zone": first_zone,
                "zone_id": first_zone,
                "id": first_zone,
                **(first_zcfg if isinstance(first_zcfg, dict) else {}),
            }
            try:
                admin.api_post(
                    client,
                    admin.csrf_token or csrf,
                    [
                        "hotels.save_zones",
                        "hotels.save_zone",
                        "hotels.update_zone",
                        "hotels.update_zones",
                        "reviews.save_zones",
                    ],
                    zone_payload,
                    assert_purge=assert_purge,
                )
            except AssertionError as exc:
                if not str(exc).startswith("None of candidate POST actions"):
                    raise

    return resp


def save_global_settings(
    admin: AdminDriver,
    client: HttpClient,
    csrf: str,
    settings_fields: dict[str, Any],
    *,
    secrets_fields: dict[str, str] | None = None,
    assert_purge: bool = True,
) -> HttpResponse:
    payload: dict[str, Any] = {
        "settings": settings_fields,
        **settings_fields,
    }
    if secrets_fields is not None:
        payload["secrets"] = secrets_fields
        for k, v in secrets_fields.items():
            payload[k] = v

    candidates = [
        "settings.save",
        "settings.update",
        "settings.save_general",
        "settings.save_all",
    ]
    _, resp = admin.api_post(client, csrf, candidates, payload, assert_purge=assert_purge)
    return resp


def submit_public_booking_lead(
    harness: E2EHarness,
    *,
    name: str = "E2E Diver Guest",
    phone: str = "+49 170 5551234",
    email: str = "diver.e2e@example.com",
    lang: str = "en",
    people: int = 2,
    hotel: str = "Swissôtel Sharm El Sheikh",
    cart: list[dict[str, Any]] | None = None,
    interest: str = "",
    gclid: str = "",
    page_path: str = "/prices",
) -> tuple[HttpClient, HttpResponse]:
    c = harness.new_client()
    r_page = c.get(page_path)
    assert r_page.status == 200, f"GET {page_path} returned {r_page.status}"
    csrf = extract_csrf_token(r_page.text)
    form: dict[str, Any] = {
        "csrf_token": csrf,
        "form_id": "booking",
        "lang": lang,
        "name": name,
        "phone": phone,
        "email": email,
        "people": str(people),
        "date": future_iso_date(14),
        "hotel": hotel,
        "interest": interest,
        "cart": json.dumps(cart or []),
        "consent": "1",
        "website": "",
    }
    if gclid:
        form["gclid"] = gclid
    resp = c.post_form(
        "/handlers/lead_capture.php",
        form,
        headers={
            "Origin": harness.base_url,
            "Referer": f"{harness.base_url}{page_path}",
        },
        ajax=True,
    )
    return c, resp


def submit_public_diver_checkin(
    harness: E2EHarness,
    *,
    name: str = "E2E Certified Diver",
    phone: str = "+44 7700 900123",
    lang: str = "en",
    hotel: str = "Coral Sea Sensatori",
    logged_dives: int = 42,
    days_since_last_dive: int = 45,
) -> tuple[HttpClient, HttpResponse]:
    c = harness.new_client()
    r_page = c.get("/check-in")
    assert r_page.status == 200, f"GET /check-in returned {r_page.status}"
    csrf = extract_csrf_token(r_page.text)
    form = {
        "csrf_token": csrf,
        "lang": lang,
        "name": name,
        "phone": phone,
        "arrival_date": future_iso_date(10),
        "hotel": hotel,
        "divers_count": "2",
        "cert_agency": "PADI",
        "cert_number": "E2E-998877",
        "logged_dives": str(logged_dives),
        "last_dive_date": past_iso_date(days_since_last_dive),
        "height_cm": "178",
        "weight_kg": "76",
        "wetsuit_size": "L",
        "fin_size": "42-43",
        "bcd_size": "L",
        "med_q1": "no",
        "med_q2": "no",
        "med_q3": "no",
        "medical_waiver": "1",
        "website": "",
    }
    resp = c.post_form(
        "/handlers/diver_checkin.php",
        form,
        headers={
            "Origin": harness.base_url,
            "Referer": f"{harness.base_url}/check-in",
        },
        ajax=True,
    )
    return c, resp


def submit_public_wa_beacon(
    harness: E2EHarness,
    *,
    item_id: str = "owd",
    item_name: str = "PADI Open Water Diver",
    value: float = 400.0,
    lang: str = "en",
    placement: str = "item_quickbook",
) -> HttpResponse:
    c = harness.new_client()
    return c.post_json(
        "/handlers/wa_click_beacon.php",
        {
            "kind": "whatsapp_click",
            "placement": placement,
            "page_url": f"{harness.base_url}/courses/padi-open-water-diver-sharm-el-sheikh",
            "lang": lang,
            "item_id": item_id,
            "item_name": item_name,
            "value": value,
            "qty": 1,
            "hotel": "Naama Bay",
        },
        headers={
            "Origin": harness.base_url,
            "Referer": f"{harness.base_url}/courses/padi-open-water-diver-sharm-el-sheikh",
        },
    )
