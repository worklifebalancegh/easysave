
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <title>
        {{ $acceptance->agreement->title }}
    </title>

    <style>

        @page {
            margin: 45px 42px 60px;
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            line-height: 1.7;
            color: #334155;
        }

        .brand {
            font-size: 26px;
            font-weight: bold;
            color: #047857;
        }

        .subtitle {
            color: #64748b;
            font-size: 10px;
        }

        .header {
            border-bottom: 3px solid #047857;
            padding-bottom: 15px;
            margin-bottom: 25px;
        }

        h1 {
            font-size: 19px;
            color: #0f172a;
            line-height: 1.4;
        }

        h2 {
            font-size: 12px;
            color: #047857;
            margin-top: 25px;
            margin-bottom: 12px;
        }

        .information {
            width: 100%;
            border-collapse: collapse;
            background: #f1f5f9;
            margin-top: 20px;
        }

        .information td {
            width: 50%;
            padding: 10px 12px;
            vertical-align: top;
        }

        .label {
            color: #64748b;
            font-size: 9px;
        }

        .value {
            color: #0f172a;
            font-weight: bold;
        }

        .terms {
            white-space: pre-wrap;
            word-wrap: break-word;
            line-height: 1.8;
        }

        .integrity {
            border: 1px solid #cbd5e1;
            padding: 15px;
            margin-top: 20px;
            page-break-inside: avoid;
        }

        .hash {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 8px;
            word-wrap: break-word;
        }

        .footer {
            position: fixed;
            bottom: -38px;
            left: 0;
            right: 0;
            border-top: 1px solid #cbd5e1;
            padding-top: 8px;
            font-size: 8px;
            color: #64748b;
        }

    </style>

</head>

<body>

    <div class="footer">

        EasySaveGH | Confidential Customer Document
        | Acceptance Reference: {{ $acceptance->id }}

    </div>

    <div class="header">

        <div class="brand">
            EasySaveGH
        </div>

        <div class="subtitle">
            Official Savings Agreement Record
        </div>

    </div>

    <h1>
        {{ $acceptance->agreement->title }}
    </h1>

    <p class="subtitle">

        Agreement Version:
        {{ $acceptance->agreement->version }}

    </p>

    <table class="information">

        <tr>

            <td>

                <div class="label">
                    Customer Reference
                </div>

                <div class="value">
                    {{ $acceptance->user_id }}
                </div>

            </td>

            <td>

                <div class="label">
                    Acceptance Reference
                </div>

                <div class="value">
                    AGR-{{ $acceptance->id }}
                </div>

            </td>

        </tr>

        <tr>

            <td>

                <div class="label">
                    Savings Challenge
                </div>

                <div class="value">

                    {{ $acceptance->challenge->name }}

                </div>

            </td>

            <td>

                <div class="label">
                    Challenge Reference
                </div>

                <div class="value">

                    {{ $acceptance->challenge->challenge_code }}

                </div>

            </td>

        </tr>

        <tr>

            <td>

                <div class="label">
                    Accepted On
                </div>

                <div class="value">

                    {{ $acceptance->accepted_at
                        ->timezone('Africa/Accra')
                        ->format('d M Y, H:i:s') }}

                    GMT

                </div>

            </td>

            <td>

                <div class="label">
                    Document Generated On
                </div>

                <div class="value">

                    {{ now('Africa/Accra')
                        ->format('d M Y, H:i:s') }}

                    GMT

                </div>

            </td>

        </tr>

    </table>

    <h2>01. Agreement Terms</h2>

    <div class="terms">{{ $acceptance->agreement->content }}</div>

    <h2>02. Electronic Acceptance Record</h2>

    <p>

        This document reproduces the savings agreement
        associated with the customer's recorded electronic
        acceptance at the date and time stated above.

    </p>

    <div class="integrity">

        <div class="value">
            Agreement Content Integrity
        </div>

        <p>

            The agreement content matches the SHA-256 hash
            recorded against the acceptance.

        </p>

        <div class="label">
            Agreement Hash
        </div>

        <div class="hash">

            {{ $acceptance->agreement_hash }}

        </div>

        <br>

        <div class="label">
            Recorded Schedule Hash
        </div>

        <div class="hash">

            {{ $acceptance->schedule_hash }}

        </div>

    </div>

    <p class="subtitle">

        This document is generated from EasySaveGH's
        recorded agreement and acceptance information.
        It is not a new agreement or a new acceptance.

    </p>

</body>

</html>
