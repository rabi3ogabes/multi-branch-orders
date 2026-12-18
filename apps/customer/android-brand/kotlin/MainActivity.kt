package com.multibrand.customer

import android.content.ComponentName
import android.content.pm.PackageManager
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

/**
 * Sufra's launcher icon follows the event theme HQ sets (National Day,
 * Ramadan, Eid…). Every icon is an activity alias in the manifest; this
 * turns the chosen one on and the others off, without closing the app.
 */
class MainActivity : FlutterActivity() {
    private val icons = listOf("default", "national_day", "ramadan", "eid")

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "sufra/app_icon")
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    "set" -> {
                        val wanted = call.argument<String>("icon")
                        if (wanted == null || wanted !in icons) {
                            result.success(false)
                        } else {
                            result.success(setIcon(wanted))
                        }
                    }
                    else -> result.notImplemented()
                }
            }
    }

    private fun alias(icon: String) =
        ComponentName(packageName, "$packageName.Icon" + icon.split('_').joinToString("") { it.replaceFirstChar(Char::uppercase) })

    /** True when the launcher icon changed. Enables the new one first, so one is always on. */
    private fun setIcon(icon: String): Boolean {
        val pm = packageManager
        val on = PackageManager.COMPONENT_ENABLED_STATE_ENABLED
        val target = alias(icon)
        if (pm.getComponentEnabledSetting(target) == on) return false
        pm.setComponentEnabledSetting(target, on, PackageManager.DONT_KILL_APP)
        for (other in icons) {
            if (other != icon) {
                pm.setComponentEnabledSetting(alias(other), PackageManager.COMPONENT_ENABLED_STATE_DISABLED, PackageManager.DONT_KILL_APP)
            }
        }
        return true
    }
}
