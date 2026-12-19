<?php

namespace Database\Seeders;

use App\Models\Country;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CountrySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void

    {

        // 1. Seed Countries
        $countries = [
            // Africa
            ['name' => 'Nigeria', 'code' => 'NG', 'flag_icon_url' => 'https://flagcdn.com/w80/ng.png'],
            ['name' => 'Ghana', 'code' => 'GH', 'flag_icon_url' => 'https://flagcdn.com/w80/gh.png'],
            ['name' => 'South Africa', 'code' => 'ZA', 'flag_icon_url' => 'https://flagcdn.com/w80/za.png'],
            ['name' => 'Kenya', 'code' => 'KE', 'flag_icon_url' => 'https://flagcdn.com/w80/ke.png'],
            ['name' => 'Egypt', 'code' => 'EG', 'flag_icon_url' => 'https://flagcdn.com/w80/eg.png'],
            ['name' => 'Morocco', 'code' => 'MA', 'flag_icon_url' => 'https://flagcdn.com/w80/ma.png'],
            ['name' => 'Algeria', 'code' => 'DZ', 'flag_icon_url' => 'https://flagcdn.com/w80/dz.png'],
            ['name' => 'Tunisia', 'code' => 'TN', 'flag_icon_url' => 'https://flagcdn.com/w80/tn.png'],
            ['name' => 'Ethiopia', 'code' => 'ET', 'flag_icon_url' => 'https://flagcdn.com/w80/et.png'],
            ['name' => 'Rwanda', 'code' => 'RW', 'flag_icon_url' => 'https://flagcdn.com/w80/rw.png'],
            ['name' => 'Uganda', 'code' => 'UG', 'flag_icon_url' => 'https://flagcdn.com/w80/ug.png'],
            ['name' => 'Tanzania', 'code' => 'TZ', 'flag_icon_url' => 'https://flagcdn.com/w80/tz.png'],
            ['name' => 'Senegal', 'code' => 'SN', 'flag_icon_url' => 'https://flagcdn.com/w80/sn.png'],
            ['name' => 'Cameroon', 'code' => 'CM', 'flag_icon_url' => 'https://flagcdn.com/w80/cm.png'],
            ['name' => 'Benin', 'code' => 'BJ', 'flag_icon_url' => 'https://flagcdn.com/w80/bj.png'],
            ['name' => 'Togo', 'code' => 'TG', 'flag_icon_url' => 'https://flagcdn.com/w80/tg.png'],
            ['name' => 'Ivory Coast', 'code' => 'CI', 'flag_icon_url' => 'https://flagcdn.com/w80/ci.png'],
            ['name' => 'Mauritius', 'code' => 'MU', 'flag_icon_url' => 'https://flagcdn.com/w80/mu.png'],
            ['name' => 'Seychelles', 'code' => 'SC', 'flag_icon_url' => 'https://flagcdn.com/w80/sc.png'],
            ['name' => 'Zimbabwe', 'code' => 'ZW', 'flag_icon_url' => 'https://flagcdn.com/w80/zw.png'],
            ['name' => 'Zambia', 'code' => 'ZM', 'flag_icon_url' => 'https://flagcdn.com/w80/zm.png'],
            ['name' => 'Botswana', 'code' => 'BW', 'flag_icon_url' => 'https://flagcdn.com/w80/bw.png'],
            ['name' => 'Namibia', 'code' => 'NA', 'flag_icon_url' => 'https://flagcdn.com/w80/na.png'],

            // Europe
            ['name' => 'United Kingdom', 'code' => 'GB', 'flag_icon_url' => 'https://flagcdn.com/w80/gb.png'],
            ['name' => 'Germany', 'code' => 'DE', 'flag_icon_url' => 'https://flagcdn.com/w80/de.png'],
            ['name' => 'France', 'code' => 'FR', 'flag_icon_url' => 'https://flagcdn.com/w80/fr.png'],
            ['name' => 'Italy', 'code' => 'IT', 'flag_icon_url' => 'https://flagcdn.com/w80/it.png'],
            ['name' => 'Spain', 'code' => 'ES', 'flag_icon_url' => 'https://flagcdn.com/w80/es.png'],
            ['name' => 'Portugal', 'code' => 'PT', 'flag_icon_url' => 'https://flagcdn.com/w80/pt.png'],
            ['name' => 'Netherlands', 'code' => 'NL', 'flag_icon_url' => 'https://flagcdn.com/w80/nl.png'],
            ['name' => 'Belgium', 'code' => 'BE', 'flag_icon_url' => 'https://flagcdn.com/w80/be.png'],
            ['name' => 'Switzerland', 'code' => 'CH', 'flag_icon_url' => 'https://flagcdn.com/w80/ch.png'],
            ['name' => 'Austria', 'code' => 'AT', 'flag_icon_url' => 'https://flagcdn.com/w80/at.png'],
            ['name' => 'Sweden', 'code' => 'SE', 'flag_icon_url' => 'https://flagcdn.com/w80/se.png'],
            ['name' => 'Norway', 'code' => 'NO', 'flag_icon_url' => 'https://flagcdn.com/w80/no.png'],
            ['name' => 'Finland', 'code' => 'FI', 'flag_icon_url' => 'https://flagcdn.com/w80/fi.png'],
            ['name' => 'Denmark', 'code' => 'DK', 'flag_icon_url' => 'https://flagcdn.com/w80/dk.png'],
            ['name' => 'Ireland', 'code' => 'IE', 'flag_icon_url' => 'https://flagcdn.com/w80/ie.png'],
            ['name' => 'Poland', 'code' => 'PL', 'flag_icon_url' => 'https://flagcdn.com/w80/pl.png'],
            ['name' => 'Czech Republic', 'code' => 'CZ', 'flag_icon_url' => 'https://flagcdn.com/w80/cz.png'],
            ['name' => 'Hungary', 'code' => 'HU', 'flag_icon_url' => 'https://flagcdn.com/w80/hu.png'],
            ['name' => 'Greece', 'code' => 'GR', 'flag_icon_url' => 'https://flagcdn.com/w80/gr.png'],
            ['name' => 'Romania', 'code' => 'RO', 'flag_icon_url' => 'https://flagcdn.com/w80/ro.png'],
            ['name' => 'Bulgaria', 'code' => 'BG', 'flag_icon_url' => 'https://flagcdn.com/w80/bg.png'],
            ['name' => 'Croatia', 'code' => 'HR', 'flag_icon_url' => 'https://flagcdn.com/w80/hr.png'],
            ['name' => 'Slovakia', 'code' => 'SK', 'flag_icon_url' => 'https://flagcdn.com/w80/sk.png'],
            ['name' => 'Slovenia', 'code' => 'SI', 'flag_icon_url' => 'https://flagcdn.com/w80/si.png'],
            ['name' => 'Estonia', 'code' => 'EE', 'flag_icon_url' => 'https://flagcdn.com/w80/ee.png'],
            ['name' => 'Latvia', 'code' => 'LV', 'flag_icon_url' => 'https://flagcdn.com/w80/lv.png'],
            ['name' => 'Lithuania', 'code' => 'LT', 'flag_icon_url' => 'https://flagcdn.com/w80/lt.png'],
            ['name' => 'Luxembourg', 'code' => 'LU', 'flag_icon_url' => 'https://flagcdn.com/w80/lu.png'],
            ['name' => 'Malta', 'code' => 'MT', 'flag_icon_url' => 'https://flagcdn.com/w80/mt.png'],
            ['name' => 'Iceland', 'code' => 'IS', 'flag_icon_url' => 'https://flagcdn.com/w80/is.png'],
            ['name' => 'Cyprus', 'code' => 'CY', 'flag_icon_url' => 'https://flagcdn.com/w80/cy.png'],
            ['name' => 'Ukraine', 'code' => 'UA', 'flag_icon_url' => 'https://flagcdn.com/w80/ua.png'],
            ['name' => 'Russia', 'code' => 'RU', 'flag_icon_url' => 'https://flagcdn.com/w80/ru.png'],
            ['name' => 'Serbia', 'code' => 'RS', 'flag_icon_url' => 'https://flagcdn.com/w80/rs.png'],
            ['name' => 'Albania', 'code' => 'AL', 'flag_icon_url' => 'https://flagcdn.com/w80/al.png'],
            ['name' => 'Schengen Area (Europe)', 'code' => 'EU', 'flag_icon_url' => 'https://flagcdn.com/w80/eu.png'],

            // North America
            ['name' => 'United States', 'code' => 'US', 'flag_icon_url' => 'https://flagcdn.com/w80/us.png'],
            ['name' => 'Canada', 'code' => 'CA', 'flag_icon_url' => 'https://flagcdn.com/w80/ca.png'],
            ['name' => 'Mexico', 'code' => 'MX', 'flag_icon_url' => 'https://flagcdn.com/w80/mx.png'],
            ['name' => 'Jamaica', 'code' => 'JM', 'flag_icon_url' => 'https://flagcdn.com/w80/jm.png'],
            ['name' => 'Bahamas', 'code' => 'BS', 'flag_icon_url' => 'https://flagcdn.com/w80/bs.png'],
            ['name' => 'Barbados', 'code' => 'BB', 'flag_icon_url' => 'https://flagcdn.com/w80/bb.png'],
            ['name' => 'Dominican Republic', 'code' => 'DO', 'flag_icon_url' => 'https://flagcdn.com/w80/do.png'],
            ['name' => 'Trinidad and Tobago', 'code' => 'TT', 'flag_icon_url' => 'https://flagcdn.com/w80/tt.png'],
            ['name' => 'Saint Kitts and Nevis', 'code' => 'KN', 'flag_icon_url' => 'https://flagcdn.com/w80/kn.png'],
            ['name' => 'Saint Lucia', 'code' => 'LC', 'flag_icon_url' => 'https://flagcdn.com/w80/lc.png'],
            ['name' => 'Grenada', 'code' => 'GD', 'flag_icon_url' => 'https://flagcdn.com/w80/gd.png'],
            ['name' => 'Antigua and Barbuda', 'code' => 'AG', 'flag_icon_url' => 'https://flagcdn.com/w80/ag.png'],
            ['name' => 'Dominica', 'code' => 'DM', 'flag_icon_url' => 'https://flagcdn.com/w80/dm.png'],

            // South America
            ['name' => 'Brazil', 'code' => 'BR', 'flag_icon_url' => 'https://flagcdn.com/w80/br.png'],
            ['name' => 'Argentina', 'code' => 'AR', 'flag_icon_url' => 'https://flagcdn.com/w80/ar.png'],
            ['name' => 'Colombia', 'code' => 'CO', 'flag_icon_url' => 'https://flagcdn.com/w80/co.png'],
            ['name' => 'Chile', 'code' => 'CL', 'flag_icon_url' => 'https://flagcdn.com/w80/cl.png'],
            ['name' => 'Peru', 'code' => 'PE', 'flag_icon_url' => 'https://flagcdn.com/w80/pe.png'],
            ['name' => 'Ecuador', 'code' => 'EC', 'flag_icon_url' => 'https://flagcdn.com/w80/ec.png'],
            ['name' => 'Uruguay', 'code' => 'UY', 'flag_icon_url' => 'https://flagcdn.com/w80/uy.png'],
            ['name' => 'Paraguay', 'code' => 'PY', 'flag_icon_url' => 'https://flagcdn.com/w80/py.png'],
            ['name' => 'Guyana', 'code' => 'GY', 'flag_icon_url' => 'https://flagcdn.com/w80/gy.png'],

            // Asia
            ['name' => 'China', 'code' => 'CN', 'flag_icon_url' => 'https://flagcdn.com/w80/cn.png'],
            ['name' => 'Japan', 'code' => 'JP', 'flag_icon_url' => 'https://flagcdn.com/w80/jp.png'],
            ['name' => 'South Korea', 'code' => 'KR', 'flag_icon_url' => 'https://flagcdn.com/w80/kr.png'],
            ['name' => 'India', 'code' => 'IN', 'flag_icon_url' => 'https://flagcdn.com/w80/in.png'],
            ['name' => 'Pakistan', 'code' => 'PK', 'flag_icon_url' => 'https://flagcdn.com/w80/pk.png'],
            ['name' => 'Bangladesh', 'code' => 'BD', 'flag_icon_url' => 'https://flagcdn.com/w80/bd.png'],
            ['name' => 'Singapore', 'code' => 'SG', 'flag_icon_url' => 'https://flagcdn.com/w80/sg.png'],
            ['name' => 'Malaysia', 'code' => 'MY', 'flag_icon_url' => 'https://flagcdn.com/w80/my.png'],
            ['name' => 'Indonesia', 'code' => 'ID', 'flag_icon_url' => 'https://flagcdn.com/w80/id.png'],
            ['name' => 'Thailand', 'code' => 'TH', 'flag_icon_url' => 'https://flagcdn.com/w80/th.png'],
            ['name' => 'Vietnam', 'code' => 'VN', 'flag_icon_url' => 'https://flagcdn.com/w80/vn.png'],
            ['name' => 'Philippines', 'code' => 'PH', 'flag_icon_url' => 'https://flagcdn.com/w80/ph.png'],
            ['name' => 'Hong Kong', 'code' => 'HK', 'flag_icon_url' => 'https://flagcdn.com/w80/hk.png'],
            ['name' => 'Taiwan', 'code' => 'TW', 'flag_icon_url' => 'https://flagcdn.com/w80/tw.png'],
            ['name' => 'Maldives', 'code' => 'MV', 'flag_icon_url' => 'https://flagcdn.com/w80/mv.png'],
            ['name' => 'Sri Lanka', 'code' => 'LK', 'flag_icon_url' => 'https://flagcdn.com/w80/lk.png'],
            ['name' => 'Nepal', 'code' => 'NP', 'flag_icon_url' => 'https://flagcdn.com/w80/np.png'],

            // Middle East
            ['name' => 'United Arab Emirates', 'code' => 'AE', 'flag_icon_url' => 'https://flagcdn.com/w80/ae.png'],
            ['name' => 'Saudi Arabia', 'code' => 'SA', 'flag_icon_url' => 'https://flagcdn.com/w80/sa.png'],
            ['name' => 'Qatar', 'code' => 'QA', 'flag_icon_url' => 'https://flagcdn.com/w80/qa.png'],
            ['name' => 'Kuwait', 'code' => 'KW', 'flag_icon_url' => 'https://flagcdn.com/w80/kw.png'],
            ['name' => 'Bahrain', 'code' => 'BH', 'flag_icon_url' => 'https://flagcdn.com/w80/bh.png'],
            ['name' => 'Oman', 'code' => 'OM', 'flag_icon_url' => 'https://flagcdn.com/w80/om.png'],
            ['name' => 'Turkey', 'code' => 'TR', 'flag_icon_url' => 'https://flagcdn.com/w80/tr.png'],
            ['name' => 'Israel', 'code' => 'IL', 'flag_icon_url' => 'https://flagcdn.com/w80/il.png'],
            ['name' => 'Jordan', 'code' => 'JO', 'flag_icon_url' => 'https://flagcdn.com/w80/jo.png'],
            ['name' => 'Lebanon', 'code' => 'LB', 'flag_icon_url' => 'https://flagcdn.com/w80/lb.png'],
            ['name' => 'Georgia', 'code' => 'GE', 'flag_icon_url' => 'https://flagcdn.com/w80/ge.png'],
            ['name' => 'Armenia', 'code' => 'AM', 'flag_icon_url' => 'https://flagcdn.com/w80/am.png'],
            ['name' => 'Azerbaijan', 'code' => 'AZ', 'flag_icon_url' => 'https://flagcdn.com/w80/az.png'],

            // Oceania
            ['name' => 'Australia', 'code' => 'AU', 'flag_icon_url' => 'https://flagcdn.com/w80/au.png'],
            ['name' => 'New Zealand', 'code' => 'NZ', 'flag_icon_url' => 'https://flagcdn.com/w80/nz.png'],
            ['name' => 'Fiji', 'code' => 'FJ', 'flag_icon_url' => 'https://flagcdn.com/w80/fj.png'],
            ['name' => 'Vanuatu', 'code' => 'VU', 'flag_icon_url' => 'https://flagcdn.com/w80/vu.png'],
            ['name' => 'Samoa', 'code' => 'WS', 'flag_icon_url' => 'https://flagcdn.com/w80/ws.png'],
        ];

        foreach ($countries as $c) {
            Country::updateOrCreate(['code' => $c['code']], $c);
        }
    }
}
