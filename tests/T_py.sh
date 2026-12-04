#!/bin/bash
# v2.4.1: checks on the Python skill scripts decoded from the plugin file.
D=$(mktemp -d)
php -r '$s=implode("",array_map("file_get_contents",array_merge(glob("/home/claude/wptest/site/wp-content/plugins/brownie/*.php"),glob("/home/claude/wptest/site/wp-content/plugins/brownie/includes/*.php")))); preg_match_all("/    \x27([\w.]+)\x27: \x27([A-Za-z0-9+\/=]+)\x27/",$s,$m,PREG_SET_ORDER); foreach($m as $x){file_put_contents($argv[1]."/".$x[1],base64_decode($x[2]));}' "$D"
cd "$D" || exit 1
chk() { if [ "$2" = "ok" ]; then echo "PASS $1"; else echo "FAIL $1 :: $2"; fi; }
r=$(python3 -c 'import brownie_pair as b; assert b.slugify("https://www.Example.co.uk:8080/x")=="www_example_co_uk"; assert b.slugify("https://mustangbranding.ca")=="mustangbranding_ca"; print("ok")' 2>&1); chk "T_py slugify" "$r"
r=$(python3 -c 'import brownie_pair as b; assert b.toml_str("a\\b\"c")=="\"a\\\\b\\\"c\""; print("ok")' 2>&1); chk "T_py toml_str escapes" "$r"
r=$(python3 -c 'import brownie_pair as b
try:
    b.toml_str("a\nb"); print("no raise")
except ValueError: print("ok")' 2>&1); chk "T_py toml_str rejects control chars" "$r"
r=$(python3 -c 'import brownie_pair as b; a=b.pair_url_allowed; assert a("https://example.com/x") and a("http://localhost/x") and a("http://10.0.0.2/x") and a("http://x.test/x") and a("http://[::1]/x"); assert not a("http://example.com/x") and not a("http://8.8.8.8/x"); print("ok")' 2>&1); chk "T_py http refusal helper" "$r"
python3 -m py_compile brownie_pair.py brownie_call.py && chk "T_py compile" ok || chk "T_py compile" fail
