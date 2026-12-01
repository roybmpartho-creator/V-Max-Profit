package com.example.data.network

import com.example.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody
import org.json.JSONObject
import java.io.IOException
import java.util.concurrent.TimeUnit

data class ApiOtpRequestResult(
    val success: Boolean,
    val message: String
)

data class ApiOtpVerifyResult(
    val success: Boolean,
    val message: String,
    val userId: String? = null,
    val referralCode: String? = null
)

data class ApiLoginResult(
    val success: Boolean,
    val message: String,
    val userId: String? = null,
    val fullName: String? = null,
    val email: String? = null,
    val country: String? = null,
    val referralCode: String? = null,
    val role: String? = null,
    val isBanned: Boolean = false,
    val availableBalance: Double = 0.0,
    val holdingBalance: Double = 0.0,
    val bonusBalance: Double = 0.0,
    val tier100Spins: Int = 0,
    val tier1000Spins: Int = 0
)

object LiveApiClient {

    val baseUrl: String
        get() = BuildConfig.BACKEND_BASE_URL.trimEnd('/')

    private val client: OkHttpClient by lazy {
        OkHttpClient.Builder()
            .connectTimeout(30, TimeUnit.SECONDS)
            .readTimeout(75, TimeUnit.SECONDS)
            .writeTimeout(30, TimeUnit.SECONDS)
            .build()
    }

    private val jsonMediaType = "application/json; charset=utf-8".toMediaType()

    suspend fun wakeUpServer(): Boolean = withContext(Dispatchers.IO) {
        try {
            val req = Request.Builder()
                .url("$baseUrl/api/health")
                .get()
                .build()
            client.newCall(req).execute().use { it.isSuccessful }
        } catch (_: Exception) {
            false
        }
    }

    suspend fun requestRegistrationOtp(
        name: String,
        email: String,
        passwordPlain: String,
        country: String,
        referralCode: String?
    ): ApiOtpRequestResult = withContext(Dispatchers.IO) {
        try {
            val payload = JSONObject().apply {
                put("fullName", name.trim())
                put("email", email.trim().lowercase())
                put("password", passwordPlain)
                put("country", country)
                if (!referralCode.isNullOrBlank()) {
                    put("referralCode", referralCode.trim())
                }
            }
            val (code, body) = executePostWithColdStartRetry("$baseUrl/api/auth/register", payload)
            val json = parseJsonSafely(body)
            val success = json?.optBoolean("success", false) == true && code in 200..299
            val msg = json?.optString("message")?.takeIf { it.isNotBlank() }
                ?: if (success) "OTP sent successfully to $email." else "Unable to send OTP to your Gmail (HTTP $code)."
            ApiOtpRequestResult(success = success, message = msg)
        } catch (_: Exception) {
            ApiOtpRequestResult(
                success = false,
                message = "Cannot reach V-Max Profit server to send Gmail OTP. Please check internet and try again."
            )
        }
    }

    suspend fun resendRegistrationOtp(email: String): ApiOtpRequestResult = withContext(Dispatchers.IO) {
        try {
            val payload = JSONObject().apply {
                put("email", email.trim().lowercase())
            }
            val (code, body) = executePostWithColdStartRetry("$baseUrl/api/auth/resend-otp", payload)
            val json = parseJsonSafely(body)
            val success = json?.optBoolean("success", false) == true && code in 200..299
            val msg = json?.optString("message")?.takeIf { it.isNotBlank() }
                ?: if (success) "OTP resent to $email." else "Failed to resend OTP (HTTP $code)."
            ApiOtpRequestResult(success = success, message = msg)
        } catch (_: Exception) {
            ApiOtpRequestResult(
                success = false,
                message = "Network error while resending OTP to Gmail."
            )
        }
    }

    suspend fun verifyRegistrationOtp(
        email: String,
        otp: String
    ): ApiOtpVerifyResult = withContext(Dispatchers.IO) {
        try {
            val payload = JSONObject().apply {
                put("email", email.trim().lowercase())
                put("otp", otp.trim())
            }
            val (code, body) = executePostWithColdStartRetry("$baseUrl/api/auth/verify-otp", payload)
            val json = parseJsonSafely(body)
            val success = json?.optBoolean("success", false) == true && code in 200..299
            val msg = json?.optString("message")?.takeIf { it.isNotBlank() }
                ?: if (success) "Email verified successfully!" else "OTP verification failed."
            val userObj = json?.optJSONObject("user")
            ApiOtpVerifyResult(
                success = success,
                message = msg,
                userId = userObj?.optString("id")?.takeIf { it.isNotBlank() },
                referralCode = userObj?.optString("referralCode")?.takeIf { it.isNotBlank() }
            )
        } catch (_: Exception) {
            ApiOtpVerifyResult(
                success = false,
                message = "Network error while verifying OTP. Please try again."
            )
        }
    }

    suspend fun loginOnServer(email: String, passwordPlain: String): ApiLoginResult? = withContext(Dispatchers.IO) {
        try {
            val payload = JSONObject().apply {
                put("email", email.trim().lowercase())
                put("password", passwordPlain)
            }
            val (code, body) = executePostWithColdStartRetry("$baseUrl/api/auth/login", payload)
            val json = parseJsonSafely(body) ?: return@withContext null
            val success = json.optBoolean("success", false) && code in 200..299
            val msg = json.optString("message", "Login response")
            val userObj = json.optJSONObject("user")
            if (!success || userObj == null) {
                return@withContext ApiLoginResult(success = false, message = msg)
            }
            ApiLoginResult(
                success = true,
                message = msg,
                userId = userObj.optString("id"),
                fullName = userObj.optString("fullName"),
                email = userObj.optString("email"),
                country = userObj.optString("country", "United States"),
                referralCode = userObj.optString("referralCode"),
                role = userObj.optString("role", "USER"),
                isBanned = userObj.optBoolean("isBanned", false),
                availableBalance = userObj.optDouble("availableBalance", 0.0),
                holdingBalance = userObj.optDouble("holdingBalance", 0.0),
                bonusBalance = userObj.optDouble("bonusBalance", 0.0),
                tier100Spins = userObj.optInt("tier100Spins", 0),
                tier1000Spins = userObj.optInt("tier1000Spins", 0)
            )
        } catch (_: Exception) {
            null
        }
    }

    suspend fun syncRegistration(
        name: String,
        email: String,
        passwordPlain: String,
        country: String,
        referralCode: String?
    ): Boolean = requestRegistrationOtp(name, email, passwordPlain, country, referralCode).success

    suspend fun syncDeposit(
        userId: String,
        email: String,
        amount: Double,
        txHash: String
    ): Boolean = withContext(Dispatchers.IO) {
        try {
            val payload = JSONObject().apply {
                put("userId", userId)
                put("email", email)
                put("amount", amount)
                put("txHash", txHash)
            }
            executePost("$baseUrl/api/deposit/verify-bep20", payload).first in 200..299
        } catch (_: Exception) {
            false
        }
    }

    suspend fun syncWithdrawal(
        userId: String,
        email: String,
        amount: Double,
        method: String,
        wallet: String
    ): Boolean = withContext(Dispatchers.IO) {
        try {
            val payload = JSONObject().apply {
                put("userId", userId)
                put("email", email)
                put("amount", amount)
                put("method", method)
                put("destinationWallet", wallet)
            }
            executePost("$baseUrl/api/wallet/withdraw", payload).first in 200..299
        } catch (_: Exception) {
            false
        }
    }

    private fun executePostWithColdStartRetry(url: String, payload: JSONObject): Pair<Int, String> {
        return try {
            val first = executePost(url, payload)
            if (first.first == 502 || first.first == 504) {
                executePost(url, payload)
            } else {
                first
            }
        } catch (e: IOException) {
            executePost(url, payload)
        }
    }

    private fun executePost(url: String, payload: JSONObject): Pair<Int, String> {
        val req = Request.Builder()
            .url(url)
            .post(payload.toString().toRequestBody(jsonMediaType))
            .build()
        client.newCall(req).execute().use { resp ->
            return resp.code to (resp.body?.string() ?: "")
        }
    }

    private fun parseJsonSafely(raw: String): JSONObject? {
        return try {
            if (raw.isBlank()) null else JSONObject(raw)
        } catch (_: Exception) {
            null
        }
    }
}
