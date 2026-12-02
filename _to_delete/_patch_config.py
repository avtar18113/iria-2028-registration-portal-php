import sys
p=sys.argv[1]; s=open(p,encoding='utf-8').read(); crlf='\r\n' in s; s=s.replace('\r\n','\n')
exec(open(sys.argv[2]).read())  # defines CONF
for a,b in CONF.items():
    if a in s: s=s.replace(a,b)
s=s.replace("define('ADMIN_KEY', 'change-this-admin-key');                           // true only while developing","define('ADMIN_KEY', 'change-this-admin-key');")
if "// true only while developing" not in s:
    s=s.replace("define('SHOW_ERRORS', false);\n","define('SHOW_ERRORS', false);                           // true only while developing\n",1)
s=s.replace("define('WHATSAPP_GROUP_URL', 'https://chat.whatsapp.com/KoliYhkt0gjLcMoTR17Zzc');","define('WHATSAPP_GROUP_URL', '');                        // IRIA 2028 delegate WhatsApp group link ('' = hidden)\ndefine('SECRETARIAT_ADDRESS', \"Organising Secretariat, IRIA 2028\\nRavindra Bhawan, Bhopal, Madhya Pradesh\\nEmail: contact@iria2028bhopal.com\");")
open(p,'w',encoding='utf-8',newline='\r\n' if crlf else '\n').write(s)
print('patched')
