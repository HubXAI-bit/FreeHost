set -ex
alive(){ sleep 8; adb shell pidof id.freehost.panel; ! adb logcat -d | grep -A8 "FATAL EXCEPTION"; }
adb install FreeHost-v1.9-beta.apk
adb shell am start -W -n id.freehost.panel/.Main
alive
adb shell uiautomator dump /sdcard/u.xml && adb pull /sdcard/u.xml
xy=$(python3 -c 'import re;m=re.search(r"Di HP ini[^>]*?bounds=\"\[(\d+),(\d+)\]\[(\d+),(\d+)\]",open("u.xml").read());a,b,c,d=map(int,m.groups());print((a+c)//2,(b+d)//2)')
adb shell input tap $xy
alive
