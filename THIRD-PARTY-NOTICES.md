# Third-party notices

FrontendForms is licensed under the [MIT license](LICENSE). It includes the following
third-party components, which keep their own licenses. All of them are open source.
The full license texts are included in this repository at the paths listed below.

| Component | Files in FrontendForms | Copyright | License | License text |
|---|---|---|---|---|
| [MF Conditional Fields](https://github.com/bomsn/mf-conditional-fields) 1.0.9 | `assets/js/mf-conditional-fields.js`, `assets/js/mf-conditional-fields.min.js` | Ali Khallad | **GPL-3.0-only** (not MIT, see below) | `assets/js/mf-conditional-fields.LICENSE.txt` |
| [Valitron](https://github.com/vlucas/valitron) | `valitron/src/Validator.php` (modified) | Vance Lucas | BSD-3-Clause | `valitron/src/LICENSE.txt` |
| [longbow.slidercaptcha](https://github.com/ArgoZhang/SliderCaptcha) (via [CodePen](https://codepen.io/piyushpd139/pen/NWbdgwB)) | `assets/js/frontendforms-slidercaptcha.js`, `assets/js/frontendforms-slidercaptcha.min.js`, slider captcha styles in `assets/css/frontendforms-frontend.css` and `.min.css` (modified) | 2019 LaoGanDie | Apache-2.0 | `licenses/Apache-2.0-SliderCaptcha.txt` |
| [Image Picker](https://github.com/rvera/image-picker) | `assets/js/image-picker.js`, `assets/js/image-picker.min.js`, `assets/css/image-picker.css` (modified), `image-picker/*` | 2013-2014 Rodrigo Vera | MIT | `licenses/MIT-image-picker.txt` |
| [Open Sans](https://github.com/googlefonts/opensans) SemiBold | `assets/fonts/OpenSans-SemiBold.ttf`, `Formelements/Captcha/fonts/OpenSans-SemiBold.ttf` | 2020 The Open Sans Project Authors | SIL Open Font License 1.1 | `assets/fonts/OFL.txt`, `Formelements/Captcha/fonts/OFL.txt` |
| [WordPress Comment Blocklist](https://github.com/splorp/wordpress-comment-blocklist) | `data/stopwords.txt` (downloaded and updated monthly) | 2011-2026 Grant Hutchinson | MIT | `licenses/MIT-wordpress-comment-blocklist.txt` |
| [SecLists](https://github.com/danielmiessler/SecLists) (most used passwords) | `data/passwords.txt` (downloaded and updated) | 2018 Daniel Miessler | MIT | `licenses/MIT-SecLists.txt` |
| [Chart.js](https://www.chartjs.org) 4.6.3 | `assets/js/chart.umd.min.js` (unmodified) | 2014-2024 Chart.js Contributors | MIT | `licenses/MIT-chartjs.txt` |
| [mime-db](https://github.com/jshttp/mime-db) | `data/mimetypes.json` | 2014 Jonathan Ong, 2015-2022 Douglas Christopher Wilson | MIT | `licenses/MIT-mime-db.txt` |
| [Responsive HTML Email Template](https://github.com/leemunroe/responsive-html-email-template) | `email-templates/template_1.html`, `email-templates/template_3.html` (modified) | 2013 Lee Munroe | MIT | `licenses/MIT-responsive-html-email-template.txt` |
| [HTML Email Boilerplate](https://github.com/seanpowell/Email-Boilerplate) | `email-templates/template_4.html` (modified) | 2010-2011 Sean Powell, The Engage Group | MIT | `licenses/MIT-Email-Boilerplate.txt` |

## Note on the GPL-3.0 component

MF Conditional Fields is used for [Inputfield dependencies](README.md#inputfield-dependencies).
It is licensed under the GNU General Public License v3.0, **not** under the MIT license of
FrontendForms. If you redistribute FrontendForms, or this file on its own, the terms of the
GPL-3.0 apply to it.

## Modifications

Files marked as "modified" were changed for FrontendForms (fe integration into the module,
prefixed CSS class names, placeholders in the email templates). The changes are part of this
repository and are licensed under the license of the respective component.
